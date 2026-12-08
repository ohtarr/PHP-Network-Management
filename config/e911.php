<?php

return [
    // Emergency Gateway SOAP/SNMP credentials (supplied via environment; never hardcode).
    'soap_user' => env('E911_SOAP_USER'),
    'soap_pass' => env('E911_SOAP_PASS'),
    'snmp_rw'   => env('E911_SNMP_RW'),

    'erl' => [
        'soap_url'  => env('E911_ERL_SOAP_URL'),
        'soap_wsdl' => env('E911_ERL_SOAP_WSDL'),
    ],

    'switch' => [
        'soap_url'  => env('E911_SWITCH_SOAP_URL'),
        'soap_wsdl' => env('E911_SWITCH_SOAP_WSDL'),
    ],
];
