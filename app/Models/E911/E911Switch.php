<?php

/*
Library for accessing E911 Gateway SWITCHES
/**/

namespace App\Models\E911;

use App\Models\E911\E911;
use Illuminate\Support\Facades\Log;
//use \EmergencyGateway\EGW;

class E911Switch extends E911
{

    protected $table = 'layer2_switches';
    //primary_Key of model.
    public $primaryKey = "switch_id";

    protected $guarded = [];

    //Never serialize SNMP credentials stored in layer2_switches.
    protected $hidden = [
        'switch_snmp_community',
        'switch_snmp_security_name',
        'switch_snmp_auth_passphrase',
        'switch_snmp_encrypt_passphrase',
    ];

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $this->soap_url = config('e911.switch.soap_url');
        $this->soap_wsdl = config('e911.switch.soap_wsdl');
    }

    public function add($ip, $vendor, $erl, $name)
    {

        $EGW = $this->getEgw();

        $params = [
            'switch_ip'             =>  $ip,
            'switch_vendor'         =>  $vendor,
            'switch_erl'            =>  $erl,
            'switch_description'    =>  $name,
        ];

        try{
            return $EGW->add_switch($params);
        } catch (\Exception $e) {
            Log::error('E911 add_switch failed', ['switch_ip' => $ip, 'message' => $e->getMessage()]);
            throw $e;
        }
    }

    public function modify($ip, $vendor, $erl, $name)
    {

        $EGW = $this->getEgw();

        $params = [
            'switch_ip'             =>  $ip,
            'switch_vendor'         =>  $vendor,
            'switch_erl'            =>  $erl,
            'switch_description'    =>  $name,
        ];

        try{
            return $EGW->update_switch($params);
        } catch (\Exception $e) {
            Log::error('E911 update_switch failed', ['switch_ip' => $ip, 'message' => $e->getMessage()]);
            throw $e;
        }
    }

    public function remove($ip)
    {

        $EGW = $this->getEgw();

        try{
            return $EGW->delete_switch($ip);
        } catch (\Exception $e) {
            Log::error('E911 delete_switch failed', ['switch_ip' => $ip, 'message' => $e->getMessage()]);
            throw $e;
        }
    }

}
//E911Switch::init();