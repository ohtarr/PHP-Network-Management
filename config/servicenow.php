<?php

return [
    // e.g. https://<instance>.service-now.com/api/now/v1/table
    'base_url' => env('SNOWBASEURL'),
    'username' => env('SNOWUSERNAME'),
    'password' => env('SNOWPASSWORD'),

    'netmon_sysid'           => env('SNOW_NETMON_SYSID'),
    'networkservices_sysid'  => env('SNOW_NETWORKSERVICES_SYSID'),
];
