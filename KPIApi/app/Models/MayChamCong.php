<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class MayChamCong extends Model
{
    use SoftDeletes;

    protected $table = 'devices';

    protected $fillable = ['name', 'driver', 'host', 'port', 'machine_number', 'comm_password', 'enabled'];

    protected $hidden = ['comm_password', 'deleted_at'];

    protected function casts(): array
    {
        return [
            'port' => 'integer',
            'machine_number' => 'integer',
            'comm_password' => 'encrypted',
            'enabled' => 'boolean',
            'last_sync_at' => 'datetime:Y-m-d H:i:s',
        ];
    }
}
