<?php

namespace App\Models\Netbox;

use App\Models\Netbox\QueryBuilder;

class PluginsQueryBuilder extends QueryBuilder
{
    public $headers;
    public $search;
    public $model;

    public function buildUrl()
    {
        return config('netbox.base_url') . "/api/plugins/" . $this->model->getApp() . "/" . $this->model->getModel() . "/";
    }

}
