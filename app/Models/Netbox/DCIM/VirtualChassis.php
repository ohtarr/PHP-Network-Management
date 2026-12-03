<?php

namespace App\Models\Netbox\DCIM;

use App\Models\Netbox\BaseModel;
use App\Models\Dhcp\ReservationV4;
use App\Models\Mist\Device;

#[\AllowDynamicProperties]
class VirtualChassis extends BaseModel
{
    protected $app = "dcim";
    protected $model = "virtual-chassis";

    protected $cachedMaster = null;

    public function devices()
    {
        return Devices::where('virtual_chassis_id',$this->id)->get();
    }

    public function getMaster()
    {
        if (!$this->cachedMaster && isset($this->master->id)) {
            $this->cachedMaster = Devices::find($this->master->id);
        }
        return $this->cachedMaster;
    }

    public function getIpAddress()
    {
        $master = $this->getMaster();
        if(isset($master) && $master)
        {
            return $master->getIpAddress();
        }
    }

    public function generateDnsName()
    {
        $newname = str_replace("/","-",$this->name);
        $newname = str_replace(".","-",$newname);
        $newname = strtolower($newname);
        return $newname;        
    }

    public function generateDnsNames()
    {
        $dnsrecords = [];
        $ip = $this->getIpAddress();
        if(!$ip)
        {
            return $dnsrecords;
        }
        $dnsrecords[] = [
            'hostname'  =>  $this->generateDnsName(),
            'data'      =>  $ip,
            'type'      =>  'a',
        ];
        return $dnsrecords;
    }

    public function getMistVirtualChassis()
    {
        return Device::findByName($this->name);
    }

    /**
     * Kea DHCPv4 reservation for this virtual chassis.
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
     * DHCP reservation parameters for this virtual chassis, sourced from its master member.
     *
     * Uses the master's IP and client ID directly; do NOT call $master->generateDhcpParams(),
     * which would redirect back here since the master is a VC member.
     *
     * @param int $irb IRB interface number used for Mist DHCP-ID generation.
     * @return array{name: string, clientid: string, ip: string, option61: bool}|null
     *         null if there is no master, no IP, or no client ID could be generated.
     */
    public function generateDhcpParams(int $irb = 0): ?array
    {
        $master = $this->getMaster();
        if (!$master) {
            return null;
        }

        $ip = $master->getIpAddress();
        if (!$ip) {
            return null;
        }

        $client = $master->generateDhcpClientId($irb);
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
}
