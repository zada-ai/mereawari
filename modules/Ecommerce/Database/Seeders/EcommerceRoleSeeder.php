<?php

namespace Modules\Ecommerce\Database\Seeders;

use App\Base\Constants\Auth\Role as RoleConstant;
use App\Models\Access\Role;
use Illuminate\Database\Seeder;

class EcommerceRoleSeeder extends Seeder
{
    public function run(): void
    {
        // Shared "Store Owner" role slug — same one Food seeds; recognized generically
        // by core, not vertical-specific. Vertical membership is determined by which
        // *Owner table (FoodStoreOwner / EcommerceStoreOwner) the user_id appears in.
        Role::firstOrCreate(
            ['slug' => RoleConstant::STORE_OWNER],
            [
                'name' => 'Store Owner',
                'description' => 'Store owner (food, ecommerce, ...)',
                'all' => false,
                'locked' => true,
            ]
        );
    }
}
