<?php

//Example Model to place in your App folder.

namespace App\Models\ServiceNow;

use ohtarr\ServiceNowModel;

class User extends ServiceNowModel
{
	protected $guarded = [];

	public $table = "sys_user";

    public $cache;

    public function __construct(array $attributes = [])
    {
        $this->snowbaseurl = config('servicenow.base_url'); //https://mycompany.service-now.com/api/now/v1/table
        $this->snowusername = config('servicenow.username');
        $this->snowpassword = config('servicenow.password');
		parent::__construct($attributes);
    }

    public function cacheAll($force = false)
    {
        if($force || !$this->cache)
        {
            $this->cache = $this->all();
        }
        return $this->cache;
    }
}
