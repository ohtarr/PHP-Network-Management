<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use App\Models\Netbox\IPAM\Prefixes;
use App\Models\Netbox\IPAM\Roles;
use App\Models\Netbox\DCIM\Sites;
use App\Models\Netbox\DCIM\DeviceTypes;
use App\Models\Gizmo\Dhcp;
use App\Models\LibreNMS\Device;
use App\Models\Mist\Device as MistDevice;

class ReportsController extends Controller
{
    public function __construct()
    {
	    //$this->middleware('auth:api');
	    $this->middleware('auth:api')->only(['getMistFirmwareMismatches']);
    }

    /**
     * @OA\Get(
     *     path="/reports/sitesubnets",
     *     summary="Get a report of all site supernet subnets",
     *     description="Returns a map of site names to their associated supernet prefixes from Netbox.",
     *     tags={"Reports"},
     *     @OA\Response(
     *         response=200,
     *         description="Site subnet report keyed by site name",
     *         @OA\JsonContent(type="object")
     *     )
     * )
     */
    public function siteSubnetReport()
    {
        $role = Roles::where('name', 'SITE_SUPERNET')->first();
        $prefixes = Prefixes::where('role_id', $role->id)->get();
        foreach($prefixes as $prefix)
        {
            if(isset($prefix->scope->name))
            {
                unset($tmp);
                $tmp['network'] = $prefix->network();
                $tmp['bitmask'] = $prefix->length();
                $sitesubnets[$prefix->scope->name]['networks'][] = $tmp;
            }
        }
        ksort($sitesubnets);
        return response()->json($sitesubnets);
    }

    /**
     * @OA\Get(
     *     path="/reports/dhcp/orphanedscopes",
     *     summary="Get DHCP scopes that are not associated with any known Netbox site",
     *     description="Compares all DHCP scopes against Netbox site supernets and returns scopes that do not fall within any known site supernet.",
     *     tags={"Reports"},
     *     @OA\Response(
     *         response=200,
     *         description="List of orphaned DHCP scopes",
     *         @OA\JsonContent(type="array", @OA\Items(type="object"))
     *     )
     * )
     */
    public function getOrphanedDhcpScopes()
    {
        $scopes = Dhcp::all();
        $netboxsites = Sites::all();
        foreach($netboxsites as $netboxsite)
        {
            $supernets = $netboxsite->getSupernets();

            foreach($supernets as $supernet)
            {
                $supernetscopes = $scopes->findOverlap($supernet->network(), $supernet->length());
                foreach($supernetscopes as $supernetscope)
                {
                    $scopes = $scopes->removeScope($supernetscope->scopeID);
                }
            }
        }
        return response()->json($scopes);
    }

    /**
     * @OA\Get(
     *     path="/reports/opengear/status",
     *     summary="Get ICMP and SNMP status of all Opengear OOB devices",
     *     description="Returns a combined status report for Opengear devices, including ICMP ping status and SNMP polling status from LibreNMS.",
     *     tags={"Reports"},
     *     @OA\Response(
     *         response=200,
     *         description="Opengear device status list sorted by site name",
     *         @OA\JsonContent(
     *             type="array",
     *             @OA\Items(
     *                 @OA\Property(property="name", type="string", example="SITE01"),
     *                 @OA\Property(property="icmp", type="object", description="LibreNMS ICMP device record"),
     *                 @OA\Property(property="snmp", type="object", description="LibreNMS SNMP device record")
     *             )
     *         )
     *     )
     * )
     */
    public function getOpengearStatus()
    {
        $final = [];
        $icmp = Device::get(['type'=>'os', 'query'=>'ping']);
        $snmp = Device::get(['type'=>'os', 'query'=>'opengear']);
        $namereg = "/(\S+)-oob/i";
        foreach($icmp as $device)
        {
            if(preg_match($namereg, $device->hostname, $hits))
            {
                $final[strtoupper($hits[1])]['icmp'] = $device;
            }
        }
        foreach($snmp as $device)
        {
            $final[strtoupper($device->hostname)]['snmp'] = $device;
        }
        ksort($final);
        foreach($final as $name => $object)
        {
            unset($tmp);
            $tmp = $object;
            $tmp['name'] = $name;
            $newarray[] = $tmp;
        }
        return response()->json($newarray);
    }

    /**
     * @OA\Get(
     *     path="/reports/mist/firmware",
     *     summary="Get Mist devices not running their Netbox default platform version",
     *     description="Pulls the full Mist org inventory (including every virtual chassis member), keeps only devices currently connected to Mist that report a running version, matches each device's model to a Netbox device type, and compares the running version to the device type's default platform. Devices that cannot be compared are returned in 'unmatched' with a reason.",
     *     tags={"Reports"},
     *     @OA\Parameter(
     *         name="type",
     *         in="query",
     *         required=false,
     *         description="Mist device type to include",
     *         @OA\Schema(type="string", enum={"all","ap","switch","gateway"}, default="all")
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Mismatched and unmatched Mist devices",
     *         @OA\JsonContent(
     *             @OA\Property(property="mismatched", type="array", @OA\Items(type="object")),
     *             @OA\Property(property="unmatched", type="array", @OA\Items(type="object"))
     *         )
     *     ),
     *     @OA\Response(response=401, description="Unauthorized"),
     *     @OA\Response(response=422, description="Invalid type")
     * )
     */
    public function getMistFirmwareMismatches(Request $request)
    {
        $user = auth()->user();
        if ($user->cant('read', MistDevice::class)) {
            abort(401, 'You are not authorized');
        }

        $type = strtolower((string) $request->query('type', 'all'));
        $types = ['all', 'ap', 'switch', 'gateway'];
        if(!in_array($type, $types, true))
        {
            abort(422, "Invalid type. Allowed values: " . implode(', ', $types));
        }

        //vc=true returns each virtual chassis member as its own inventory record
        $filters = ['vc' => 'true'];
        if($type != 'all')
        {
            $filters['type'] = $type;
        }

        $platforms = DeviceTypes::getDefaultPlatformsByModel();
        $devices = MistDevice::getAllPages(null, $filters);

        $mismatched = [];
        $unmatched = [];
        foreach($devices as $device)
        {
            //only compare devices currently connected to Mist that report a running version
            if(empty($device->connected) || empty($device->version))
            {
                continue;
            }
            $model = $device->model ?? null;
            $version = $device->version ?? null;
            $record = [
                'name'              =>  $device->name ?? null,
                'serial'            =>  $device->serial ?? null,
                'mac'               =>  $device->mac ?? null,
                'type'              =>  $device->type ?? null,
                'model'             =>  $model,
                'site_id'           =>  $device->site_id ?? null,
                'vc_mac'            =>  $device->vc_mac ?? null,
                'running_version'   =>  $version,
            ];

            $key = strtoupper(trim((string) $model));
            if(!$key || !isset($platforms[$key]))
            {
                $record['reason'] = 'No Netbox device type matches this model';
                $unmatched[] = $record;
                continue;
            }
            $record['netbox_device_type_id'] = $platforms[$key]['device_type_id'];
            $default = $platforms[$key]['default_platform'];
            if(!$default)
            {
                $record['reason'] = 'Netbox device type has no default platform';
                $unmatched[] = $record;
                continue;
            }
            $record['default_version'] = $default;
            if($version !== $default)
            {
                $mismatched[] = $record;
            }
        }

        return response()->json([
            'mismatched'    =>  $mismatched,
            'unmatched'     =>  $unmatched,
        ]);
    }
}
