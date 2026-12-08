<?php

namespace App\Models\Mist;

use Illuminate\Database\Eloquent\Model;
use App\Models\Mist\QueryBuilder;

class BaseModel extends Model
{
    protected $primaryKey = 'id2';
    protected $search;
    protected static $mistapp;
    protected static $mistmodel;

    public static function getQuery()
    {
        $qb = new QueryBuilder;
        $qb->model = new static;
        return $qb;
    }

    public static function getOrgId()
    {
        return config('mist.org_id');
    }

    public static function getApp()
    {
        return static::$mistapp;
    }

    public static function getModel()
    {
        return static::$mistmodel;
    }

    public static function getPath()
    {
        return static::getApp() . "/" . static::getOrgId() . "/" . static::getModel();
    }

    public static function hydrateOne($data)
    {
        $object = new static;
        foreach($data as $key => $value)
        {
            $object->$key = $value;
        }
        return $object;
    }

    public static function hydrateMany($response)
    {
        $objects = [];
        foreach($response as $item)
        {
            $object = static::hydrateOne($item);
            $objects[] = $object;
        }
        return collect($objects);
    }

    public function fresh($with = [])
    {
        if(isset($this->id))
        {
            return $this->find($this->id);
        }
    }

    public static function all($columns = [])
    {
        return static::getQuery()->get();
    }
    
    public static function where($column, $value)
    {
        return static::getQuery()->where($column, $value);
    }

    public static function get($path = null)
    {
        return static::getQuery()->get($path);
    }
    
    public static function first($path = null)
    {
        return static::getQuery()->first($path);
    }

    /**
     * GET every page of a Mist list endpoint using Mist's limit/page query parameters.
     * Keeps requesting pages until one comes back empty or contains nothing new
     * (the latter guards against an endpoint that ignores 'page' and repeats itself).
     */
    public static function getAllPages($path = null, array $filters = [], int $limit = 1000, int $maxPages = 100)
    {
        $path = $path ?? static::getPath();
        $items = [];
        for($page = 1; $page <= $maxPages; $page++)
        {
            $query = static::getQuery();
            foreach($filters as $key => $value)
            {
                $query->where($key, $value);
            }
            $results = $query->where('limit', $limit)->where('page', $page)->get($path, 1);
            if(!is_array($results) || count($results) == 0)
            {
                break;
            }
            $new = 0;
            foreach($results as $result)
            {
                $hash = md5(json_encode($result));
                if(!isset($items[$hash]))
                {
                    $items[$hash] = $result;
                    $new++;
                }
            }
            if($new == 0)
            {
                break;
            }
        }
        return static::hydrateMany(array_values($items));
    }

    public static function create(array $params)
    {
        return static::getQuery()->post(static::getPath(), $params);
    }

    public function update(array $attributes = [], array $options = [])
    {
        $path = $this->getPath() . "/" . $this->id;
        return $this->getQuery()->put($path, $attributes);
    }

//    public function delete($path, array $params)
//    {
//        return static::getQuery()->delete($path, $params);
//    } 

}
