<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MayChamCong extends Model
{
    protected $table = 'devices';

    protected $fillable = ['name', 'driver', 'host', 'port', 'machine_number', 'comm_password', 'enabled'];

    protected $hidden = ['comm_password'];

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
