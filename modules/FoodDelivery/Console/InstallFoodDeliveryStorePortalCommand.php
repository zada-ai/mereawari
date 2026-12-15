<?php

namespace Modules\FoodDelivery\Console;

use Illuminate\Console\Command;

/**
 * @group Food-Command-Install-Store-Portal
 *
 * Install/ops: ensure Vite/Inertia wrappers exist under resources/js/Pages/food-delivery/store
 * so the restaurant portal pages load (requires addon enabled).
 */
class InstallFoodDeliveryStorePortalCommand extends Command
{
    protected $signature = 'food-delivery:install-store-portal {--force : Run without confirmation}';

    protected $description = 'Install Inertia wrappers for the Food Delivery restaurant portal pages';

    /** Create missing store-portal Inertia wrappers and clear a stale public/hot file. */
    public function handle(): int
    {
        if ((int) get_settings('food-delivery-addon') !== 1) {
            $this->error('Food Delivery addon is not enabled. Run: php artisan food-delivery:install');

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm('Ensure restaurant portal Vite wrappers exist?', true)) {
            $this->warn('Cancelled.');

            return self::FAILURE;
        }

        $this->ensureInertiaWrappers();

        $hotFile = public_path('hot');
        if (is_file($hotFile)) {
            @unlink($hotFile);
            $this->line('Removed stale public/hot (use npm run build, or run npm run dev while developing).');
        }

        $this->newLine();
        $this->info('Food Delivery restaurant portal wrappers ready.');
        $this->line('Portal login: /food-delivery/store/login');
        $this->warn('Run: npm run build  (then hard-refresh the browser)');

        return self::SUCCESS;
    }

    /** Create missing resources/js/Pages/food-delivery/store/* Vue re-export wrappers. */
    private function ensureInertiaWrappers(): void
    {
        $wrappers = [
            'login.vue' => '../../../../../modules/FoodDelivery/resources/js/Pages/store/login.vue',
            'dashboard.vue' => '../../../../../modules/FoodDelivery/resources/js/Pages/store/dashboard.vue',
            'branches.vue' => '../../../../../modules/FoodDelivery/resources/js/Pages/store/branches.vue',
            'menu/index.vue' => '../../../../../../modules/FoodDelivery/resources/js/Pages/store/menu/index.vue',
            'menu/category-form.vue' => '../../../../../../modules/FoodDelivery/resources/js/Pages/store/menu/category-form.vue',
            'menu/item-form.vue' => '../../../../../../modules/FoodDelivery/resources/js/Pages/store/menu/item-form.vue',
            'menu/item-customize.vue' => '../../../../../../modules/FoodDelivery/resources/js/Pages/store/menu/item-customize.vue',
            'orders/index.vue' => '../../../../../../modules/FoodDelivery/resources/js/Pages/store/orders/index.vue',
            'orders/show.vue' => '../../../../../../modules/FoodDelivery/resources/js/Pages/store/orders/show.vue',
            'profile.vue' => '../../../../../modules/FoodDelivery/resources/js/Pages/store/profile.vue',
            'documents.vue' => '../../../../../modules/FoodDelivery/resources/js/Pages/store/documents.vue',
            'owner-documents/index.vue' => '../../../../../../modules/FoodDelivery/resources/js/Pages/store/owner-documents/index.vue',
            'owner-documents/document-upload.vue' => '../../../../../../modules/FoodDelivery/resources/js/Pages/store/owner-documents/document-upload.vue',
            'branch-documents/index.vue' => '../../../../../../modules/FoodDelivery/resources/js/Pages/store/branch-documents/index.vue',
            'branch-documents/document-upload.vue' => '../../../../../../modules/FoodDelivery/resources/js/Pages/store/branch-documents/document-upload.vue',
            'pos/index.vue' => '../../../../../../modules/FoodDelivery/resources/js/Pages/store/pos/index.vue',
            'pos/receipt.vue' => '../../../../../../modules/FoodDelivery/resources/js/Pages/store/pos/receipt.vue',
            'promo-codes/index.vue' => '../../../../../../modules/FoodDelivery/resources/js/Pages/store/promo-codes/index.vue',
            'promo-codes/create.vue' => '../../../../../../modules/FoodDelivery/resources/js/Pages/store/promo-codes/create.vue',
            'offers/index.vue' => '../../../../../../modules/FoodDelivery/resources/js/Pages/store/offers/index.vue',
            'offers/create.vue' => '../../../../../../modules/FoodDelivery/resources/js/Pages/store/offers/create.vue',
            'reports/index.vue' => '../../../../../../modules/FoodDelivery/resources/js/Pages/store/reports/index.vue',
            'refunds/index.vue' => '../../../../../../modules/FoodDelivery/resources/js/Pages/store/refunds/index.vue',
            'team/index.vue' => '../../../../../../modules/FoodDelivery/resources/js/Pages/store/team/index.vue',
        ];

        foreach ($wrappers as $relativePath => $importPath) {
            $wrapperFile = base_path('resources/js/Pages/food-delivery/store/'.$relativePath);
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
            $this->line('Created wrapper: resources/js/Pages/food-delivery/store/'.$relativePath);
        }
    }
}
