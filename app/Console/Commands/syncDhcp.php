<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Netbox\DCIM\Devices;
use App\Models\Netbox\DCIM\VirtualChassis;
use App\Models\Netbox\VIRTUALIZATION\VirtualMachines;
use App\Models\Dhcp\SubnetV4;
use App\Models\Dhcp\SubnetV4Collection;
use App\Models\Dhcp\ReservationV4;
use App\Models\Dhcp\ReservationV4Collection;
use Illuminate\Support\Facades\Log;

class syncDhcp extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'netman:syncDhcp
        {--id= : Only sync the Netbox device with this ID}
        {--name= : Only sync the Netbox device with this name}
        {--dry-run : Show what would be deleted/added without changing Kea}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Sync DHCP reservations from netbox to KEA';

    /**
     * Execute the console command.
     *
     * @return int
     */

    public $scopes;
    public $netboxdevices;
    public $generated;
    public $reservations;
    public $nmreservations;
    public $actionable;

    /** Number of errors during the run; non-zero makes handle() return 1. */
    public $failures = 0;
    /** Kea subnet IDs whose scope or reservations could not be loaded. */
    public $failedScopeIds = [];
    public $deleteCount = 0;
    public $addCount = 0;

    /** Netbox device/VC for each generated reservation, keyed like $generated. */
    public $generatedDevices = [];
    /** Keys of generated reservations that share a name/IP/MAC/client ID with another (full set check). */
    public $conflictedKeys = null;
    /** Generated reservations (by spl_object_id) skipped at delete time because another Netbox device owns a reservation. */
    public $quarantined = [];
    /** Cached Netbox name lookups for the single device ownership check. */
    public $netboxNameCache = [];
    /** Number of Netbox data conflicts found; each also counts as a failure. */
    public $conflicts = 0;

    public function handle()
    {
        if($this->option('id') && $this->option('name'))
        {
            $this->error("Specify only one of --id or --name.");
            return 1;
        }
        if($this->isDryRun())
        {
            print "DRY RUN: no changes will be made to Kea." . PHP_EOL;
        }
        $start = microtime(true);
        try {
            $this->getNetboxDevices();
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());
            return 1;
        }
        //print count($this->getAllReservations()) . PHP_EOL;
        //print count($this->getAllNetmanReservations()) . PHP_EOL;
        //print count($this->reservationsToDelete()) . PHP_EOL;
        //print count($this->reservationsToAdd()) . PHP_EOL;
        //print "Generated Reservations:" . PHP_EOL;
        //print_r($this->generateReservations());
        //print "Reservations to Delete:" . PHP_EOL;
        //print_r($this->reservationsToDelete());
        $this->deleteReservations();
        //print "Reservations to Add:" . PHP_EOL;
        //print_r($this->reservationsToAdd());
        $this->addReservations();
        $end = microtime(true);
        $duration = $end - $start;
        $verb = $this->isDryRun() ? "Would delete" : "Deleted";
        $verb2 = $this->isDryRun() ? "would add" : "added";
        print "{$verb} {$this->deleteCount}, {$verb2} {$this->addCount}, conflicts {$this->conflicts}, failures {$this->failures}." . PHP_EOL;
        if($this->conflicts)
        {
            $this->warn("{$this->conflicts} Netbox data conflict(s) found; affected devices were skipped. Fix in Netbox.");
        }
        print "Completed in {$duration} seconds." . PHP_EOL;
        if($this->failures)
        {
            $this->error("Completed with {$this->failures} failure(s).");
            return 1;
        }
        return 0;
    }

    public function isDryRun()
    {
        return (bool) $this->option('dry-run');
    }

    /** One-line summary of a reservation for log output; safe when fields are missing. */
    public function describeReservation($res)
    {
        $id = ($res->hwAddress ?? null) ?: ($res->clientId ?? '');
        $ip = $res->ipAddress ?? '';
        $desc = $res->usercontext->description ?? '';
        return "{$id} - {$ip} - {$desc}";
    }

    /** "NAME (Type id N)" for the Netbox object behind a generated reservation key. */
    public function describeGeneratedDevice($key)
    {
        $device = $this->generatedDevices[$key] ?? null;
        if(!$device)
        {
            return "unknown device (generated #{$key})";
        }
        return ($device->name ?? '?') . " (" . class_basename($device) . " id " . ($device->id ?? '?') . ")";
    }

    /** Print and log a Netbox data conflict; counts as a failure so the run exits 1. */
    public function reportConflict($message, array $context = [])
    {
        print "CONFLICT: {$message}" . PHP_EOL;
        Log::warning("syncDhcp conflict: {$message}", $context);
        $this->conflicts++;
        $this->failures++;
    }

    public function getSingleNetboxDevice()
    {
        $id = $this->option('id');
        $name = $this->option('name');
        if($id)
        {
            $device = Devices::find($id);
        } else {
            $device = Devices::where('name', $name)->first();
        }
        if(!$device)
        {
            return null;
        }
        //Virtual chassis members are represented by their virtual chassis
        if(isset($device->virtual_chassis->id))
        {
            $vc = VirtualChassis::find($device->virtual_chassis->id);
            if($vc)
            {
                return $vc;
            }
        }
        return $device;
    }

    public function getNetboxDevices()
    {
        if(!$this->netboxdevices && ($this->option('id') || $this->option('name')))
        {
            $device = $this->getSingleNetboxDevice();
            if(!$device)
            {
                throw new \RuntimeException("Netbox device not found.");
            }
            print "Single device mode: {$device->name}" . PHP_EOL;
            $this->netboxdevices = collect([$device]);
        }
        if(!$this->netboxdevices)
        {
            print "Fetching Netbox Devices..." . PHP_EOL;
            $devices = Devices::where('exclude','config_context')->where('fields','id,name,serial,device_type,primary_ip,virtual_chassis,vc_position,vc_priority,custom_fields')->where('virtual_chassis_member', 'false')->where('name__empty','false')->where('limit','9999')->get();
            $vcs = VirtualChassis::where('fields','id,name,master,member_count,members')->where('limit','9999')->get();
            $merged = $devices->merge($vcs);
            print "Netbox Devices: " . count($merged) . PHP_EOL;
            $this->netboxdevices = $merged;
        }
        return $this->netboxdevices;
    }

    public function generateReservations()
    {
        if(!$this->generated)
        {
            print "Generating DHCP Reservations from Netbox Devices..." . PHP_EOL;
            $reservations = [];
            $nbdevices = $this->getNetboxDevices();
            foreach($nbdevices as $nbdevice)
            {
                print "Generating DHCP Reservations for device {$nbdevice->name} ..." . PHP_EOL;
                try {
                    $res = $nbdevice->generateKeaReservation();
                } catch (\Throwable $e) {
                    print "FAILED to generate reservation for device {$nbdevice->name}: {$e->getMessage()}" . PHP_EOL;
                    $this->failures++;
                    continue;
                }
                if($res)
                {
                    print "Success!" . PHP_EOL;
                    $this->generatedDevices[count($reservations)] = $nbdevice;
                    $reservations[] = $res;
                }
            }
            print "Generated Reservations : " . count($reservations) . PHP_EOL;
            $this->generated = new ReservationV4Collection($reservations);
        }
        return $this->generated;
    }

    public function isSingleDevice()
    {
        return (bool) ($this->option('id') || $this->option('name'));
    }

    /**
     * All Kea scopes, or in single device mode only the scope(s) of the generated reservation(s).
     */
    public function getDhcpScopes()
    {
        if(!$this->scopes)
        {
            if($this->isSingleDevice())
            {
                $scopes = [];
                foreach($this->generateReservations()->pluck('subnetId')->unique() as $subnetId)
                {
                    try {
                        $scope = SubnetV4::find((int) $subnetId);
                    } catch (\Exception $e) {
                        print "FAILED to fetch scope {$subnetId}: {$e->getMessage()}" . PHP_EOL;
                        $this->failedScopeIds[] = (int) $subnetId;
                        $this->failures++;
                        continue;
                    }
                    if(!$scope)
                    {
                        print "FAILED to fetch scope {$subnetId}: not found" . PHP_EOL;
                        $this->failedScopeIds[] = (int) $subnetId;
                        $this->failures++;
                        continue;
                    }
                    $scopes[] = $scope;
                }
                $this->scopes = new SubnetV4Collection($scopes);
            } else {
                $this->scopes = SubnetV4::all();
            }
        }
        return $this->scopes;
    }

    public function findDhcpScopeCached($scopeid)
    {
        return $this->getDhcpScopes()->where('scopeID', $scopeid)->first();
    }

    public function getAllReservations()
    {
        if(!$this->reservations)
        {
            print "Fetching DHCP Reservations from KEA..." . PHP_EOL;
            $scopes = $this->getDhcpScopes();
            $allres = [];
            foreach($scopes as $scope)
            {
                print "PROCESSING SCOPE {$scope->subnet}" . PHP_EOL;
                try {
                    $reservations = $scope->getReservations();
                } catch (\Exception $e) {
                    print "FAILED to fetch reservations for scope {$scope->subnet}: {$e->getMessage()}" . PHP_EOL;
                    $this->failedScopeIds[] = (int) $scope->id;
                    $this->failures++;
                    continue;
                }
                foreach($reservations as $res)
                {
                    $allres[] = $res;
                }
            }
            $this->reservations = new ReservationV4Collection($allres);
        }
        return $this->reservations;
    }

    /**
     * Keys of generated reservations that share a name, IP, MAC or client ID with another
     * generated reservation. Netbox should never produce these; every device involved is
     * reported and skipped (no "first one wins") so a human can fix Netbox.
     */
    public function getConflictedKeys()
    {
        if($this->conflictedKeys === null)
        {
            $this->conflictedKeys = [];
            foreach($this->generateReservations()->findDuplicates() as $dup)
            {
                $devices = array_map(function ($key) {
                    return $this->describeGeneratedDevice($key);
                }, $dup['keys']);
                $this->reportConflict("duplicate {$dup['type']} '{$dup['value']}' generated by: " . implode(', ', $devices) . ". Skipping these devices.", [
                    'type'    => $dup['type'],
                    'value'   => $dup['value'],
                    'devices' => $devices,
                ]);
                foreach($dup['keys'] as $key)
                {
                    $this->conflictedKeys[$key] = true;
                }
            }
        }
        return $this->conflictedKeys;
    }

    /**
     * Generated reservations that are safe to act on: excludes any that conflict with another
     * generated reservation, and any whose Kea scope (or its reservations) could not be loaded,
     * since we can't see what already exists there.
     */
    public function getActionableReservations()
    {
        if(!$this->actionable)
        {
            $conflicted = $this->getConflictedKeys();
            $this->getAllReservations(); // populates failedScopeIds
            $this->actionable = $this->generateReservations()->filter(function ($gres, $key) use ($conflicted) {
                if(isset($conflicted[$key]))
                {
                    return false; // already reported by getConflictedKeys()
                }
                if(in_array((int) ($gres->subnetId ?? 0), $this->failedScopeIds, true))
                {
                    print "SKIPPING " . $this->describeReservation($gres) . ": reservations for its scope could not be loaded." . PHP_EOL;
                    return false;
                }
                return true;
            })->values();
        }
        return $this->actionable;
    }

/*       [
        "ipAddress" => "10.13.177.139",
        "scopeId" => "10.13.176.0",
        "clientId" => "00-0f-e5-0f-bb-29",
        "name" => "MAC000FE50FBB29.kiewitplaza.com",
        "description" => "NETMAN-KHONEFDFPDU0101",
        "supportedType" => "Both",
      ],
 */
    public function getAllNetmanReservations()
    {
        if(!$this->nmreservations)
        {
            print "Fetching NETMAN-managed DHCP Reservations from Kea..." . PHP_EOL;
            $nmres = [];
            foreach($this->getAllReservations() as $res)
            {
                if(str_starts_with($res->usercontext->description ?? '', ReservationV4::DESCRIPTION_PREFIX))
                {
                    $nmres[] = $res;
                }
            }
            $this->nmreservations = new ReservationV4Collection($nmres);
        }
        return $this->nmreservations;
    }

    public function formatMacAddress($mac)
    {
        $hex = strtolower(preg_replace('/[^0-9a-fA-F]/', '', $mac));
        return implode(':', str_split($hex, 2));
    }

    public function reservationsToAdd()
    {
        $add = [];
        foreach($this->getActionableReservations() as $gres)
        {
            if(isset($this->quarantined[spl_object_id($gres)]))
            {
                continue; // conflict reported in reservationsToDelete()
            }
            $ipres = null;
            $clientidres = null;
            $hwres = null;
            if($gres->ipAddress)
            {
                $ipres = $this->getAllReservations()->findByIpAddress($gres->ipAddress)->first();
            }
            if($gres->clientId)
            {
                $clientidres = $this->getAllReservations()->findByClientId($gres->clientId)->first();
            }
            if($gres->hwAddress)
            {
                $hwres = $this->getAllReservations()->findByHwAddress($gres->hwAddress)->first();
            }
            if(!$ipres && !$clientidres && !$hwres)
            {
                print "No ipres, clientidres, and hwres for {$gres->ipAddress}... need to add res" . PHP_EOL;
                $add[] = $gres;
            }
        }
        return new ReservationV4Collection($add);
    }

    public function addReservations()
    {
        print "ADDING reservations..." . PHP_EOL;
        foreach($this->reservationsToAdd() as $res)
        {
            print "Processing ADD Reservation " . $this->describeReservation($res) . PHP_EOL;
            if($this->isDryRun())
            {
                print "DRY RUN: would add:" . PHP_EOL;
                print_r($res);
                $this->addCount++;
                continue;
            }
            try{
                $result = ReservationV4::createRaw($res);
            } catch (\Exception $e) {
                print "FAILED to add reservation: {$e->getMessage()}" . PHP_EOL;
                $this->failures++;
                continue;
            }
            print_r($result);
            $this->addCount++;
        }
    }

    /**
     * For each generated reservation, find existing Kea reservations by NETMAN description,
     * IP, MAC and client ID. Any found reservation that does not fully match the generated
     * one (IP, identifier and description) is marked for deletion.
     *
     * Single device mode can't compare against the other devices, so before deleting a
     * reservation carrying a different NETMAN- name it checks Netbox: if that device still
     * exists it's reported as a conflict and nothing is deleted or added for this device.
     */
    public function reservationsToDelete()
    {
        $delete = [];
        $all = $this->getAllReservations();
        foreach($this->getActionableReservations() as $gres)
        {
            $description = $gres->usercontext->description ?? '';

            $lookups = [
                'NETMAN' => $this->getAllNetmanReservations()->filter(function ($res) use ($description) {
                    return strcasecmp($res->usercontext->description ?? '', $description) === 0;
                }),
                'IP' => $gres->ipAddress ? $all->findByIpAddress($gres->ipAddress) : collect(),
                'MAC' => $all->findByHwAddress($gres->hwAddress ?? ''),
                'CLIENTID' => $all->findByClientId($gres->clientId ?? ''),
            ];

            //keyed by IP since deletes are done by IP; prevents duplicates across lookups
            $candidates = [];
            foreach($lookups as $type => $found)
            {
                foreach($found as $res)
                {
                    if(ReservationV4::matches($res, $gres) || isset($delete[$res->ipAddress]) || isset($candidates[$res->ipAddress]))
                    {
                        continue;
                    }
                    $candidates[$res->ipAddress] = [$type, $res];
                }
            }

            if($this->isSingleDevice() && $this->ownedByOtherNetboxDevice($candidates, $gres))
            {
                $this->quarantined[spl_object_id($gres)] = true;
                continue;
            }

            foreach($candidates as $ip => [$type, $res])
            {
                print "{$type} RESERVATION needs to be deleted:" . PHP_EOL;
                print_r($res);
                print "GENERATED:" . PHP_EOL;
                print_r($gres);
                $delete[$ip] = $res;
            }
        }
        return new ReservationV4Collection(array_values($delete));
    }

    /**
     * Cautious single device ownership check. Reports a conflict for every delete candidate
     * whose NETMAN- name differs from the generated one and still exists in Netbox.
     *
     * @param  array  $candidates  [ip => [lookupType, reservation]]
     * @return bool   true if any candidate belongs to another existing Netbox device.
     */
    public function ownedByOtherNetboxDevice(array $candidates, $gres)
    {
        $ownDescription = $gres->usercontext->description ?? '';
        $blocked = false;
        foreach($candidates as [$type, $res])
        {
            $description = $res->usercontext->description ?? '';
            if(!str_starts_with($description, ReservationV4::DESCRIPTION_PREFIX) || strcasecmp($description, $ownDescription) === 0)
            {
                continue; // not NETMAN-managed (Netbox wins) or our own stale reservation
            }
            $otherName = substr($description, strlen(ReservationV4::DESCRIPTION_PREFIX));
            if($this->netboxNameExists($otherName))
            {
                $this->reportConflict("{$type} match: Kea reservation " . $this->describeReservation($res) . " belongs to Netbox device '{$otherName}', which still exists. Skipping {$ownDescription}.", [
                    'lookup'    => $type,
                    'existing'  => $this->describeReservation($res),
                    'generated' => $this->describeReservation($gres),
                    'owner'     => $otherName,
                ]);
                $blocked = true;
            }
        }
        return $blocked;
    }

    /**
     * Whether a Netbox device or virtual chassis with this exact name exists.
     * A lookup error counts as "exists" so the caller errs on the side of not deleting.
     */
    public function netboxNameExists($name)
    {
        if(!array_key_exists($name, $this->netboxNameCache))
        {
            try {
                $this->netboxNameCache[$name] = (bool) (Devices::where('name', $name)->first() ?? VirtualChassis::where('name', $name)->first());
            } catch (\Exception $e) {
                print "FAILED to look up '{$name}' in Netbox ({$e->getMessage()}); treating it as existing." . PHP_EOL;
                $this->netboxNameCache[$name] = true;
            }
        }
        return $this->netboxNameCache[$name];
    }

    public function reservationsToDeleteOld()
    {
        $delete = [];
        foreach($this->getAllNetmanReservations() as $nmkey => $nmres)
        {
            $match = null;
            if($nmres->ipAddress)
            {
                $ipres = $this->generateReservations()->findByIpAddress($nmres->ipAddress)->first();
                if($ipres)
                {
                    if($ipres->hwAddress)
                    {
                        
                        if(!(
                            ($nmres->hwAddress !== null && $ipres->hwAddress !== null && strcasecmp(preg_replace('/[^a-zA-Z0-9]/', '', $nmres->hwAddress), preg_replace('/[^a-zA-Z0-9]/', '', $ipres->hwAddress)) === 0)
                            && ($nmres->usercontext->description !== null && $ipres->usercontext->description !== null && strcasecmp($nmres->usercontext->description, $ipres->usercontext->description) === 0)
                        ))
                        {
                            print "NETMAN_RESERVATION needs to be deleted:" . PHP_EOL;
                            print_r($nmres);
                            print "GENERATED_RESERVATION:" . PHP_EOL;
                            print_r($ipres);
                            $delete[] = $nmres;
                            continue;
                        }
                    } elseif($ipres->clientId) {
                        if(!(
                            ($nmres->clientId !== null && $ipres->clientId !== null && strcasecmp(preg_replace('/[^a-zA-Z0-9]/', '', $nmres->clientId), preg_replace('/[^a-zA-Z0-9]/', '', $ipres->clientId)) === 0)
                            && ($nmres->usercontext->description !== null && $ipres->usercontext->description !== null && strcasecmp($nmres->usercontext->description, $ipres->usercontext->description) === 0)
                        ))
                        {
                            print "NETMAN_RESERVATION needs to be deleted:" . PHP_EOL;
                            print_r($nmres);
                            print "GENERATED:" . PHP_EOL;
                            print_r($ipres);
                            $delete[] = $nmres;
                            continue;
                        }
                    }
                }
            }
        }
        foreach($this->generateReservations() as $gres)
        {
            $ipres = null;
            $clientidres = null;
            $hwres = null;
            if($gres->ipAddress)
            {
                $ipres = $this->getAllReservations()->findByIpAddress($gres->ipAddress)->first();
                if($ipres)
                {
                    //Check if reservation matches generated
                    if($ipres->hwAddress)
                    {
                        if(!(
                            ($gres->hwAddress !== null && $ipres->hwAddress !== null && strcasecmp(preg_replace('/[^a-zA-Z0-9]/', '', $gres->hwAddress), preg_replace('/[^a-zA-Z0-9]/', '', $ipres->hwAddress)) === 0)
                            && ($gres->usercontext->description !== null && $ipres->usercontext->description !== null && strcasecmp($gres->usercontext->description, $ipres->usercontext->description) === 0)
                        ))
                        {
                            print "RESERVATION needs to be deleted:" . PHP_EOL;
                            print_r($ipres);
                            print "GENERATED:" . PHP_EOL;
                            print_r($gres);
                            $delete[] = $ipres;
                            continue;
                        }
                    } elseif($ipres->clientId) {
                        if(!(
                            ($gres->clientId !== null && $ipres->clientId !== null && strcasecmp(preg_replace('/[^a-zA-Z0-9]/', '', $gres->clientId), preg_replace('/[^a-zA-Z0-9]/', '', $ipres->clientId)) === 0)
                            && ($gres->usercontext->description !== null && $ipres->usercontext->description !== null && strcasecmp($gres->usercontext->description, $ipres->usercontext->description) === 0)
                        ))
                        {
                            print "RESERVATION needs to be deleted:" . PHP_EOL;
                            print_r($ipres);
                            print "GENERATED:" . PHP_EOL;
                            print_r($gres);
                            $delete[] = $ipres;
                            continue;
                        }
                    }
                }
            }
            if($gres->clientId)
            {
                $clientidres = $this->getAllReservations()->findByClientId($gres->clientId)->first();
                if($clientidres)
                {
                    if(!(
                        ($gres->ipAddress !== null && $clientidres->ipAddress !== null && strcasecmp($gres->ipAddress, $clientidres->ipAddress) === 0)
                        && ($gres->usercontext->description !== null && $clientidres->usercontext->description !== null && strcasecmp($gres->usercontext->description, $clientidres->usercontext->description) === 0)
                    ))
                    {
                        print "RESERVATION needs to be deleted:" . PHP_EOL;
                        print_r($clientidres);
                        print "GENERATED:" . PHP_EOL;
                        print_r($gres);
                        $delete[] = $clientidres;
                        continue;
                    }
                }
            }
            if($gres->hwAddress)
            {
                $hwres = $this->getAllReservations()->findByHwAddress($gres->hwAddress)->first();
                if($hwres)
                {
                    if(!(
                        ($gres->ipAddress !== null && $hwres->ipAddress !== null && strcasecmp($gres->ipAddress, $hwres->ipAddress) === 0)
                        && ($gres->usercontext->description !== null && $hwres->usercontext->description !== null && strcasecmp($gres->usercontext->description, $hwres->usercontext->description) === 0)
                    ))
                    {
                        print "RESERVATION needs to be deleted:" . PHP_EOL;
                        print_r($hwres);
                        print "GENERATED:" . PHP_EOL;
                        print_r($gres);
                        $delete[] = $hwres;
                        continue;
                    }
                }
            }
        }
        return new ReservationV4Collection($delete);
    }

    public function deleteReservations()
    {
        print "DELETING reservations..." . PHP_EOL;
        foreach($this->reservationsToDelete() as $res)
        {
            print "Processing DELETE Reservation " . $this->describeReservation($res) . PHP_EOL;
            if($this->isDryRun())
            {
                print "DRY RUN: would delete {$res->ipAddress}" . PHP_EOL;
                // simulate the delete so the add preview reflects the post-delete state
                $this->forgetReservation($res->ipAddress);
                $this->deleteCount++;
                continue;
            }
            try{
                $response = ReservationV4::deleteByIp($res->ipAddress);
            } catch (\Exception $e) {
                print "FAILED to delete reservation: {$e->getMessage()}" . PHP_EOL;
                $this->failures++;
                continue;
            }
            print_r($response);
            // Kea result 0 = deleted, 3 = not found (already gone); either way drop it from the cache
            $reply = is_array($response) ? ($response[0] ?? null) : $response;
            if(isset($reply->result) && in_array((int) $reply->result, [0, 3], true))
            {
                $this->forgetReservation($res->ipAddress);
                $this->deleteCount++;
            } else {
                print "FAILED to delete reservation!" . PHP_EOL;
                $this->failures++;
            }
        }
    }

    /**
     * Remove a reservation from the cached Kea reservation lists so that
     * reservationsToAdd() sees the post-delete state within the same run.
     */
    public function forgetReservation($ipAddress)
    {
        $keep = function ($res) use ($ipAddress) {
            return ($res->ipAddress ?? null) !== $ipAddress;
        };
        if($this->reservations)
        {
            $this->reservations = $this->reservations->filter($keep)->values();
        }
        if($this->nmreservations)
        {
            $this->nmreservations = $this->nmreservations->filter($keep)->values();
        }
    }

}
