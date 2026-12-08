<?php

/*
Library for accessing E911 Gateway
/**/

namespace App\Models\E911;

use Illuminate\Database\Eloquent\Model;
use \EmergencyGateway\EGW;

class E911 extends Model
{
    //primary_Key of model.
    protected $username;
    protected $password;
    protected $snmp_community;
    public $soap_url;
    public $soap_wsdl;

    protected $connection = 'mysql-E911';

    protected $guarded = [];

    //Never serialize gateway credentials.
    protected $hidden = ['username', 'password', 'snmp_community'];

    public $where = [];

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $this->username = config('e911.soap_user');
        $this->password = config('e911.soap_pass');
        $this->snmp_community = config('e911.snmp_rw');
    }

    //Reads go through Eloquent; writes must use the gateway SOAP API.
    public function newEloquentBuilder($query)
    {
        return new ReadOnlyBuilder($query);
    }

    protected function performInsert(\Illuminate\Database\Eloquent\Builder $query)
    {
        throw new \LogicException('The E911 gateway database is read-only. Use the gateway SOAP API.');
    }

    protected function performUpdate(\Illuminate\Database\Eloquent\Builder $query)
    {
        throw new \LogicException('The E911 gateway database is read-only. Use the gateway SOAP API.');
    }

    protected function performDeleteOnModel()
    {
        throw new \LogicException('The E911 gateway database is read-only. Use the gateway SOAP API.');
    }

    public function getEgw()
    {
        return new EGW(
            $this->soap_url,
            $this->soap_wsdl,
            $this->username,
            $this->password,
            $this->snmp_community,
        );
    }

}