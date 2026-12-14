<?php

namespace App\Models\Admin;

use Illuminate\Database\Eloquent\Model;
use Nicolaslopezj\Searchable\SearchableTrait;

class DriverCommissionGroup extends Model
{
    use SearchableTrait;

    protected $table = 'driver_commission_groups';

    protected $fillable = ['name', 'commission_type', 'commission_value', 'active'];

    protected $casts = [
        'active' => 'boolean',
        'commission_value' => 'float',
    ];

    protected $searchable = [
        'columns' => [
            'driver_commission_groups.name' => 20,
        ],
    ];

    public function drivers()
    {
        return $this->hasMany(Driver::class, 'commission_group_id', 'id');
    }
}
