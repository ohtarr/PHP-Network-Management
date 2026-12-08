<?php

/*
Library for accessing E911 GATEWAY ERLs
/**/

namespace App\Models\E911;

use App\Models\E911\E911;
//use \EmergencyGateway\EGW;
use App\Models\TMS\TMS;
use Illuminate\Support\Facades\Log;

class E911Erl extends E911
{

    protected $table = 'locations';
    //primary_Key of model.
    public $primaryKey = "location_id";

    protected $guarded = [];

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $this->soap_url = config('e911.erl.soap_url');
        $this->soap_wsdl = config('e911.erl.soap_wsdl');
    }

    public function add($name, array $address, $elin = null)
    {

        /* $address format
            [
                "LOC" => "ste 25",
                "HNO" => "123",
                "RD" => "test st",
                "A3" => "Omaha",
                "A1" => "NE",
                "country" => "us",
                "PC" => "68137",
            ]
        */
        $EGW = $this->getEgw();

/*         if($address['country'] == "CAN")
        {
            $elin = $this->getTMSElin();
            if(!$elin)
            {
                $elin = $this->reserveElin();
            }
            if(!$elin)
            {
                throw \Exception('Unable to find an ELIN for Canadian site!');
            }
        }
        print_r($elin); */
        try{
            return $EGW->addERL($name,$address,$elin);
        } catch (\Exception $e) {
            Log::error('E911 addERL failed', ['erl' => $name, 'message' => $e->getMessage()]);
            throw $e;
        }
    }

    public function remove($name)
    {

        $EGW = $this->getEgw();

        try{
            return $EGW->deleteERL($name);
        } catch (\Exception $e) {
            Log::error('E911 deleteERL failed', ['erl' => $name, 'message' => $e->getMessage()]);
            throw $e;
        }
    }

/*     public function getTMSElin()
    {
        $tms = new TMS(config('tms.url'),config('tms.username'),config('tms.password'));
        $elins = $tms->getCaElins();
        $elin = $elins->where('name',$this->erl_id)->first();
        if($elin)
        {
            return $elin;
        }
    }

    public function reserveElin()
    {
        $tms = new TMS(config('tms.url'),config('tms.username'),config('tms.password'));
        return $tms->reserveCaElin($this->erl_id);
    }

    public function releaseElin()
    {
        $elin = $this->getTMSElin();
        if(!$elin)
        {
            return null;
        }
        $tms = new TMS(config('tms.url'),config('tms.username'),config('tms.password'));
        return $tms->releaseCaElin($elin['id']);
    } */

}