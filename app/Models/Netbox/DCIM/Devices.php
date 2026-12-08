<?php

namespace App\Models\Netbox\DCIM;

use App\Models\Netbox\BaseModel;
use App\Models\Netbox\IPAM\IpAddresses;
use App\Models\Mist\Device as MistDevice;
use App\Models\Dhcp\ReservationV4;
use App\Models\Device\Device;
use App\Models\SnipeIT\Assets;

#[\AllowDynamicProperties]
class Devices extends BaseModel
{
    protected $app = "dcim";
    protected $model = "devices";

    protected $virtualChassis = null;
    protected $cachedIp = null;

    public function location()
    {
        return Locations::find($this->location->id);
    }

    public function address()
    {
        return $this->location()->address();
    }

    public function coordinates()
    {
        return $this->location()->coordinates();
    }

    public function rack()
    {
        if(isset($this->rack->id))
        {
            return Racks::find($this->rack->id);
        }
    }

    public function polling()
    {
        if($this->custom_fields->POLLING === true)
        {
            return $this->location()->polling();
        }
        return false;
    }

    public function alerting()
    {
        if($this->custom_fields->ALERT === true)
        {
            return $this->location()->alerting();
        }
        return false;
    }

    public function interfaces()
    {
        return Interfaces::where('device_id', $this->id)->limit(99999999)->get();
    }

    public function frontPorts()
    {
        return FrontPorts::where('device_id', $this->id)->limit(99999999)->get();
    }

    public function rearPorts()
    {
        return RearPorts::where('device_id', $this->id)->limit(99999999)->get();
    }

    public function moduleBays()
    {
        return ModuleBays::where('device_id', $this->id)->limit(99999999)->get();
    }

    public function powerPorts()
    {
        return PowerPorts::where('device_id', $this->id)->limit(99999999)->get();
    }

    public function addModuleBay($name, $label, $position)
    {
        $params = [
            "device" => $this->id,
            "name"  => $name,
            "label" => $label,
            "position"  => $position,
        ];
        try{
            $new = ModuleBays::create($params);
        } catch (\Exception $e) {
            return "Failed to create Module Bay!";
        }
        return $new;
    }

    public function generateNameLabel()
    {
        if(isset($this->name))
        {
            //Add code to handle STACK member ID
            return $this->name;
        }
    }

    public function generateCableLabels()
    {
        //Add code here to generate CABLE LABELS for this device.
    }

    public function getIpAddress()
    {
        if ($this->cachedIp !== null) {
            return $this->cachedIp;
        }
        $reg = "/(\d{1,3}\.\d{1,3}\.\d{1,3}\.\d{1,3})\/(\d{1,2})/";
        if(isset($this->primary_ip->address))
        {
            $ip = $this->primary_ip->address;
            if(preg_match($reg, $ip, $hits))
            {
                return $this->cachedIp = $hits[1];
            }
        } elseif(isset($this->custom_fields->ip)) {
            return $this->cachedIp = $this->custom_fields->ip;
        } elseif(isset($this->virtual_chassis->master->id)){
            $master = $this->getVirtualChassisMaster();
            if(isset($master->primary_ip->address))
            {
                $ip = $master->primary_ip->address;
                if(preg_match($reg, $ip, $hits))
                {
                    return $this->cachedIp = $hits[1];
                }
            } elseif(isset($master->custom_fields->ip)) {
                return $this->cachedIp = $master->custom_fields->ip;
            }
        }
    }

    public function getMgmtIp()
    {
        if(isset($this->primary_ip->id))
        {
            $address = IpAddresses::find($this->primary_ip->id);
            if(isset($address->id))
            {
                if(isset($address->address))
                {
                    return $address;
                }
            }
        }
    }

    public function getMgmtInterface()
    {
        if(isset($this->primary_ip->id))
        {
            $address = IpAddresses::find($this->primary_ip->id);
            if(isset($address->id))
            {
                if(isset($address->assigned_object_type) && $address->assigned_object_type == "dcim.interface")
                {
                    if(isset($address->assigned_object_id))
                    {
                        $interface = Interfaces::find($address->assigned_object_id);
                        if(isset($interface->id))
                        {
                            return $interface;
                        }
                    }

                }
            }
        }
    }

    public function getMistDeviceBySerial()
    {
        if(isset($this->serial) && $this->serial)
        {
            return MistDevice::findByserial($this->serial);
        }
    }

    public function getMistDeviceByName()
    {
        if(isset($this->name) && $this->name)
        {
            return MistDevice::findByName($this->name);
        }
    }

    public function getNetmanDevice()
    {
        return Device::where('netbox_type', static::class)->where('netbox_id', $this->id)->first();
    }

    public function renameInterfaces($vcposition)
    {
        $reg = "/^(\S+)-(\d)\/(\d)\/(\d{1,2})$/";
        foreach($this->interfaces() as $interface)
        {
            if(preg_match($reg, $interface->name, $hits))
            {
                if($hits[2] != $vcposition)
                {
                    $name = $hits[1] . "-" . $vcposition . "/" . $hits[3] . "/" . $hits[4];
                    $interface->update(['name'  =>  $name]);
                }
            }
        }
    }

    public function renameInterfaces2($vcposition)
    {
        $reg = "/^(\S+)-(\d)\/(\d)\/(\d{1,2})$/";
        foreach($this->interfaces() as $interface)
        {
            if(preg_match($reg, $interface->name, $hits))
            {
                if($hits[2] != $vcposition)
                {
                    $name = $hits[1] . "-" . $vcposition . "/" . $hits[3] . "/" . $hits[4];
                    $label = $hits[4];
                    //$interface->update(['name'  =>  $name]);
                    $tomodify[] = [
                        'id'    =>  $interface->id,
                        'name'  =>  $name,
                        'label' =>  $label,
                    ];
                }
            }
        }
        $path = config('netbox.base_url') . "/api/dcim/interfaces/";
        $response = $this->update2($tomodify, $path);
    }

    public function getVirtualChassis()
    {
        if (!$this->virtualChassis && isset($this->virtual_chassis->id)) {
            $this->virtualChassis = VirtualChassis::find($this->virtual_chassis->id);
        }
        return $this->virtualChassis;
    }

    public function getVirtualChassisMaster()
    {
        $vc = $this->getVirtualChassis();
        if ($vc) {
            return $vc->getMaster();
        }
        return null;
    }

    public function generateDnsName()
    {
        if(isset($this->virtual_chassis->name))
        {
            $name = $this->virtual_chassis->name;
        } else {
            $name = $this->name;
        }
        $newname = str_replace("/","-",$name);
        $newname = str_replace(".","-",$newname);
        $newname = strtolower($newname);
        return $newname;
    }

    public function generateDnsNames()
    {
        $dnsrecords = [];
        if(isset($this->virtual_chassis->id))
        {
            return $dnsrecords;
        }
        $ip = $this->getIpAddress();
        if(!$ip)
        {
            return $dnsrecords;
        }
        $newname = str_replace("/","-",$this->name);
        $newname = str_replace(".","-",$newname);
        $newname = strtolower($newname);
        $dnsrecords[] = [
            'hostname'  =>  $newname,
            'data'      =>  $ip,
            'type'      =>  'a',
        ];
        return $dnsrecords;
    }

    /**
     * Kea DHCPv4 reservation for this device. VC members resolve to their chassis reservation.
     *
     * @param int $irb IRB interface number used for Mist DHCP-ID generation.
     */
    public function generateKeaReservation(int $irb = 0): ?object
    {
        $params = $this->generateDhcpParams($irb);
        if (!$params) {
            return null;
        }

        return ReservationV4::generateKeaReservation($params['name'], $params['clientid'], $params['option61'], $params['ip']);
    }

    /**
     * DHCP reservation parameters for this device. VC members return their chassis' parameters.
     *
     * @param int $irb IRB interface number used for Mist DHCP-ID generation.
     * @return array{name: string, clientid: string, ip: string, option61: bool}|null
     *         null if the device has no IP or no client ID could be generated.
     */
    public function generateDhcpParams(int $irb = 0): ?array
    {
        if (isset($this->virtual_chassis->id)) {
            $vc = $this->getVirtualChassis();
            return $vc ? $vc->generateDhcpParams($irb) : null;
        }

        $ip = $this->getIpAddress();
        if (!$ip) {
            return null;
        }

        $client = $this->generateDhcpClientId($irb);
        if (!$client) {
            return null;
        }

        return [
            'name'     => $this->name,
            'clientid' => $client['id'],
            'ip'       => $ip,
            'option61' => $client['option61'],
        ];
    }

    public function getDhcpReservationByIp()
    {
        $ip = $this->getIpAddress();
        if(isset($ip) && $ip)
        {
            return ReservationV4::findByIp($ip);
        }
    }

    public function getSnipeitAsset()
    {
        $serial = $this->serial ?? null;
        if($serial)
        {
            return Assets::findByTag($serial);
        }
    }

    /**
     * Resolve the DHCP client identifier. Ordered fallback chain; first strategy
     * to yield a non-empty ID wins.
     *
     * @param int $irb IRB interface number used for Mist DHCP-ID generation.
     * @return array{id: string, option61: bool}|null
     */
    public function generateDhcpClientId(int $irb = 0): ?array
    {
        $strategies = [
            fn () => $this->dhcpIdFromCustomField(),   // client-id or MAC, per custom_fields->dhcp_option61
            fn () => $this->dhcpIdFromMist($irb),        // option 61 client-id (Juniper)
            fn () => $this->dhcpIdFromSnipeIt(),       // MAC
            fn () => $this->dhcpIdFromNetman(),        // MAC
        ];

        foreach ($strategies as $strategy) {
            if ($result = $strategy()) {
                return $result;
            }
        }

        return null;
    }

    /**
     * custom_fields->dhcp_id, with custom_fields->dhcp_option61 (boolean) deciding whether it is
     * an option 61 client-id (true) or a MAC / hw-address (false or not set).
     */
    private function dhcpIdFromCustomField(): ?array
    {
        $id = ReservationV4::normalizeDhcpId($this->custom_fields->dhcp_id ?? null);
        if (!$id) {
            return null;
        }

        $option61 = filter_var($this->custom_fields->dhcp_option61 ?? false, FILTER_VALIDATE_BOOLEAN);

        return ['id' => $id, 'option61' => $option61];
    }

    private function dhcpIdFromMist(int $irb): ?array
    {
        if (($this->device_type->manufacturer->name ?? null) !== 'Juniper') {
            return null;
        }

        $mist = $this->getMistDeviceBySerial();
        if (!isset($mist->id)) {
            return null;
        }

        $id = ReservationV4::normalizeDhcpId($mist->generateDhcpIdHex($irb));

        return $id ? ['id' => $id, 'option61' => true] : null;
    }

    private function dhcpIdFromSnipeIt(): ?array
    {
        $asset = $this->getSnipeitAsset();
        $id = ReservationV4::normalizeDhcpId($asset->custom_fields->mac->value ?? null);

        return $id ? ['id' => $id, 'option61' => false] : null;
    }

    private function dhcpIdFromNetman(): ?array
    {
        $nmdevice = $this->getNetmanDevice();
        if (!isset($nmdevice->id)) {
            return null;
        }

        $id = ReservationV4::normalizeDhcpId($nmdevice->getMac());

        return $id ? ['id' => $id, 'option61' => false] : null;
    }
}
