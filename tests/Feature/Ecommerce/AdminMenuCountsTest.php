<?php

namespace Tests\Feature\Ecommerce;

use Illuminate\Support\Facades\DB;
use Modules\Ecommerce\Models\EcommerceStore;
use Modules\Ecommerce\Models\EcommerceStoreOwner;
use Modules\Ecommerce\Services\EcommerceAdminCounts;

/**
 * The approval badges in the admin sidebar: the same rule as the "pending" queue pages, so a badge never disagrees
 * with the list it opens.
 */
class AdminMenuCountsTest extends EcommerceTestCase
{
    private function owner(string $status, bool $approve): EcommerceStoreOwner
    {
        $user = DB::table('users')->insertGetId(['name' => "Owner {$status}"]);

        return EcommerceStoreOwner::query()->create(['user_id' => $user, 'status' => $status, 'approve' => $approve, 'active' => true]);
    }

    public function test_only_sellers_waiting_for_approval_are_counted(): void
    {
        $this->owner('approved', true);
        $this->owner('pending', false);
        $this->owner('pending', false);
        $this->owner('suspended', false);   // suspended is not "waiting"

        $this->assertSame(2, app(EcommerceAdminCounts::class)->menu()['pending_owners']);
    }

    public function test_only_branches_waiting_for_approval_are_counted(): void
    {
        $this->makeSeller('Live shop');                                           // approved
        $this->makeSeller('Waiting shop', null, ['approve' => false, 'status' => 'pending']);
        $this->makeSeller('Suspended shop', null, ['approve' => false, 'status' => 'suspended']);

        $this->assertSame(1, app(EcommerceAdminCounts::class)->menu()['pending_stores']);
    }

    public function test_the_numbers_match_the_queue_pages_filter(): void
    {
        $this->makeSeller('Waiting shop', null, ['approve' => false, 'status' => 'pending']);

        $queue = EcommerceStore::query()->where('approve', false)->where('status', '!=', 'suspended')->count();

        $this->assertSame($queue, app(EcommerceAdminCounts::class)->menu()['pending_stores']);
    }

    public function test_the_menu_reads_the_prop_the_admin_middleware_shares(): void
    {
        $menu = file_get_contents(base_path('modules/Ecommerce/resources/js/Components/EcommerceMenu.vue'));
        $middleware = file_get_contents(base_path('modules/Ecommerce/Http/Middleware/EnsureEcommerceAdminAccess.php'));

        $this->assertStringContainsString("Inertia::share('ecommerceMenuCounts'", $middleware);
        $this->assertStringContainsString('$page.props.ecommerceMenuCounts', $menu);
        // the cross-module links only show when Food's admin is switched on (they open Food's pages)
        $this->assertStringContainsString('foodDeliveryAddonEnabled', $menu);
    }
}
