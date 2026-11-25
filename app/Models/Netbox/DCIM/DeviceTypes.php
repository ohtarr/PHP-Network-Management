<?php

namespace App\Models\Netbox\DCIM;

use App\Models\Netbox\BaseModel;

#[\AllowDynamicProperties]
class DeviceTypes extends BaseModel
{
    protected $app = "dcim";
    protected $model2 = "device-types";
    //public $model;

    public function getModel()
    {
        return $this->model2;
    }

    public static function generateMistCustomVersions()
    {
        $custom = [];
        $types = static::where('cf_ADD_MIST_CUSTOM_VERSION', 'true')->get();
        foreach($types as $type)
        {
            if(isset($type->default_platform->name) && $type->default_platform->name)
            {
                $custom[$type->model] = $type->default_platform->name;
            }
        }
        return $custom;
    }

    /**
     * Every device type keyed by upper-cased model, with its default platform name (null if none set).
     * If two device types share a model, one with a default platform wins over one without.
     */
    public static function getDefaultPlatformsByModel()
    {
        $map = [];
        $types = static::where('limit', 1000)->get();
        foreach($types as $type)
        {
            if(!isset($type->model) || !$type->model)
            {
                continue;
            }
            $key = strtoupper(trim($type->model));
            $platform = $type->default_platform->name ?? null;
            if(isset($map[$key]) && $map[$key]['default_platform'] && !$platform)
            {
                continue;
            }
            $map[$key] = [
                'device_type_id'    =>  $type->id,
                'default_platform'  =>  $platform,
            ];
        }
        return $map;
    }
}