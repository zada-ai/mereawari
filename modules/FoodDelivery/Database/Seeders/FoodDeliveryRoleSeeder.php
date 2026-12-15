<?php

namespace Modules\FoodDelivery\Database\Seeders;

use App\Base\Constants\Auth\Role as RoleConstant;
use App\Models\Access\Role;
use Illuminate\Database\Seeder;

class FoodDeliveryRoleSeeder extends Seeder
{
    public function run(): void
    {
        Role::firstOrCreate(
            ['slug' => RoleConstant::STORE_OWNER],
            [
                'name' => 'Store Owner',
                'description' => 'Food delivery restaurant store owner',
                'all' => false,
                'locked' => true,
            ]
        );
    }
}
