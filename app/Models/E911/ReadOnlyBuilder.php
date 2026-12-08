<?php

namespace App\Models\E911;

use Illuminate\Database\Eloquent\Builder;
use LogicException;

/*
Eloquent builder that refuses every write.
The E911 gateway database is read-only for this application; changes must go through the
gateway SOAP API (see E911Erl / E911Switch add, modify, remove).
/**/
class ReadOnlyBuilder extends Builder
{
    private function refuse(): never
    {
        throw new LogicException('The E911 gateway database is read-only. Use the gateway SOAP API (add/modify/remove) to make changes.');
    }

    public function update(array $values) { $this->refuse(); }
    public function upsert(array $values, $uniqueBy, $update = null) { $this->refuse(); }
    public function increment($column, $amount = 1, array $extra = []) { $this->refuse(); }
    public function decrement($column, $amount = 1, array $extra = []) { $this->refuse(); }
    public function delete() { $this->refuse(); }
    public function forceDelete() { $this->refuse(); }
    public function insert(...$args) { $this->refuse(); }
    public function insertGetId(...$args) { $this->refuse(); }
    public function insertOrIgnore(...$args) { $this->refuse(); }
    public function insertUsing(...$args) { $this->refuse(); }
    public function truncate() { $this->refuse(); }
}
