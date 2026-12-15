<?php

namespace Modules\WhatsApp\Database\Seeders;

use App\Base\Constants\Auth\Permission as PermissionSlug;
use App\Base\Constants\Auth\Role as RoleSlug;
use App\Models\Access\Permission;
use App\Models\Access\Role;
use Illuminate\Database\Seeder;

class WhatsAppPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $definitions = [
            PermissionSlug::WHATSAPP => [
                'name' => 'whatsapp',
                'description' => 'WhatsApp Booking Agent addon',
                'main_menu' => 'whatsapp',
                'sub_menu' => null,
                'main_link' => 'whatsapp',
            ],
            PermissionSlug::WHATSAPP_CONFIGURATION => [
                'name' => 'whatsapp_configuration',
                'description' => 'WhatsApp configuration',
                'main_menu' => 'whatsapp',
                'sub_menu' => null,
                'main_link' => 'whatsapp_configuration',
            ],
            PermissionSlug::WHATSAPP_SESSIONS => [
                'name' => 'whatsapp_sessions',
                'description' => 'WhatsApp sessions',
                'main_menu' => 'whatsapp',
                'sub_menu' => null,
                'main_link' => 'whatsapp_sessions',
            ],
            PermissionSlug::WHATSAPP_CONVERSATIONS => [
                'name' => 'whatsapp_conversations',
                'description' => 'WhatsApp conversations',
                'main_menu' => 'whatsapp',
                'sub_menu' => null,
                'main_link' => 'whatsapp_conversations',
            ],
            PermissionSlug::WHATSAPP_MESSAGE_LOGS => [
                'name' => 'whatsapp_message_logs',
                'description' => 'WhatsApp message logs',
                'main_menu' => 'whatsapp',
                'sub_menu' => null,
                'main_link' => 'whatsapp_message_logs',
            ],
            PermissionSlug::WHATSAPP_TEMPLATES => [
                'name' => 'whatsapp_templates',
                'description' => 'WhatsApp templates',
                'main_menu' => 'whatsapp',
                'sub_menu' => null,
                'main_link' => 'whatsapp_templates',
            ],
            PermissionSlug::WHATSAPP_REPORTS => [
                'name' => 'whatsapp_reports',
                'description' => 'WhatsApp reports',
                'main_menu' => 'whatsapp',
                'sub_menu' => null,
                'main_link' => 'whatsapp_reports',
            ],
            PermissionSlug::WHATSAPP_FLOW_EDITOR => [
                'name' => 'whatsapp_flow_editor',
                'description' => 'WhatsApp conversation flow editor',
                'main_menu' => 'whatsapp',
                'sub_menu' => null,
                'main_link' => 'whatsapp_flow_editor',
            ],
            PermissionSlug::WHATSAPP_ADDONS => [
                'name' => 'whatsapp_addons',
                'description' => 'WhatsApp addon purchase code + installer',
                'main_menu' => 'addons',
                'sub_menu' => null,
                'main_link' => 'whatsapp_addons',
            ],
        ];

        $permissionIds = [];

        foreach ($definitions as $slug => $attributes) {
            $permission = Permission::query()->updateOrCreate(
                ['slug' => $slug],
                $attributes
            );
            $permissionIds[] = $permission->id;
        }

        $superAdmin = Role::query()->where('slug', RoleSlug::SUPER_ADMIN)->first();
        if ($superAdmin && $permissionIds !== []) {
            $superAdmin->permissions()->syncWithoutDetaching($permissionIds);
        }
    }
}
