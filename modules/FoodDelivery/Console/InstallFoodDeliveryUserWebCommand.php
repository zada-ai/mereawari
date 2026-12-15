<?php

namespace Modules\FoodDelivery\Console;

use App\Models\Setting;
use Illuminate\Console\Command;
use Modules\FoodDelivery\Config\Settings as FoodSettings;
use Modules\FoodDelivery\Database\Seeders\FoodDeliveryUserWebDemoSeeder;

/**
 * @group Food-Command-Install-User-Web
 *
 * Install/ops: enable the customer website sub-addon (setting, demo seed, and
 * Inertia wrappers under resources/js/Pages/food-delivery/user-web).
 */
class InstallFoodDeliveryUserWebCommand extends Command
{
    protected $signature = 'food-delivery:install-user-web {--force : Run without confirmation}';

    protected $description = 'Enable the Food Delivery customer website (user web sub-addon)';

    /** Enable user-web setting, seed demo data, and ensure Inertia wrappers exist. */
    public function handle(): int
    {
        if ((int) get_settings('food-delivery-addon') !== 1) {
            $this->error('Base Food Delivery addon is not enabled. Run: php artisan food-delivery:install');

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm('Enable Food Delivery customer website (user web addon)?', true)) {
            $this->warn('Installation cancelled.');

            return self::FAILURE;
        }

        $this->info('Running Food Delivery migrations (user web setting)...');
        $this->call('migrate', [
            '--path' => 'modules/FoodDelivery/Database/migrations/2026_06_10_000010_seed_food_delivery_user_web_addon_setting.php',
            '--force' => true,
        ]);

        $definition = FoodSettings::definitions()['food-delivery-user-web-addon'] ?? [
            'field' => 'select',
            'option_value' => '{"yes":1,"no":0}',
        ];

        Setting::updateOrCreate(
            ['name' => 'food-delivery-user-web-addon'],
            [
                'category' => FoodSettings::CATEGORY,
                'value' => '1',
                'field' => $definition['field'],
                'option_value' => $definition['option_value'] ?? null,
                'group_name' => null,
            ]
        );

        Setting::clearSettingsCache();

        $this->info('Seeding demo banners and store offers...');
        $this->call('db:seed', [
            '--class' => FoodDeliveryUserWebDemoSeeder::class,
            '--force' => true,
        ]);

        $this->ensureInertiaWrapper();

        $hotFile = public_path('hot');
        if (is_file($hotFile)) {
            @unlink($hotFile);
            $this->line('Removed stale public/hot (use npm run build, or run npm run dev while developing).');
        }

        $this->newLine();
        $this->info('Food Delivery user web addon enabled successfully.');
        $this->line('Customer site: /food-delivery');
        $this->warn('Run: npm run build  (then hard-refresh the browser)');

        return self::SUCCESS;
    }

    /** Create missing resources/js/Pages/food-delivery/user-web/* Vue re-export wrappers. */
    private function ensureInertiaWrapper(): void
    {
        $wrappers = [
            'index.vue' => '../../../../../modules/FoodDelivery/resources/js/Pages/user-web/index.vue',
            'restaurants/index.vue' => '../../../../../../modules/FoodDelivery/resources/js/Pages/user-web/restaurants/index.vue',
            'restaurants/show.vue' => '../../../../../../modules/FoodDelivery/resources/js/Pages/user-web/restaurants/show.vue',
            'search/index.vue' => '../../../../../../modules/FoodDelivery/resources/js/Pages/user-web/search/index.vue',
            'cart/index.vue' => '../../../../../../modules/FoodDelivery/resources/js/Pages/user-web/cart/index.vue',
            'checkout/index.vue' => '../../../../../../modules/FoodDelivery/resources/js/Pages/user-web/checkout/index.vue',
            'orders/show.vue' => '../../../../../../modules/FoodDelivery/resources/js/Pages/user-web/orders/show.vue',
            'profile.vue' => '../../../../../modules/FoodDelivery/resources/js/Pages/user-web/profile.vue',
        ];

        foreach ($wrappers as $relativePath => $importPath) {
            $wrapperFile = base_path('resources/js/Pages/food-delivery/user-web/'.$relativePath);
            $wrapperDir = dirname($wrapperFile);

            if (is_file($wrapperFile)) {
                continue;
            }

            if (! is_dir($wrapperDir)) {
                mkdir($wrapperDir, 0755, true);
            }

            $content = <<<VUE
<script>
import Page from '{$importPath}';

export default Page;
</script>
VUE;

            file_put_contents($wrapperFile, $content);
            $this->line('Created Inertia wrapper: resources/js/Pages/food-delivery/user-web/'.$relativePath);
        }
    }
}
