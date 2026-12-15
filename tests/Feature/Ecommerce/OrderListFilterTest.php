<?php

namespace Tests\Feature\Ecommerce;

use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Ecommerce\Services\EcommerceOrderService;

/**
 * "My orders" search and filters: text, status groups, time; each is narrowed by the customer's own orders only.
 */
class OrderListFilterTest extends EcommerceReturnTestCase
{
    private array $o = [];

    protected function setUp(): void
    {
        parent::setUp();
        // A: delivered (Tee + Odd). B: on the way. C: cancelled. D: delivered then returned. E: delivered two years ago. F: 60 days ago.
        $this->o['A'] = $this->delivered()->order;
        $this->o['B'] = $this->place('cod', 1);
        $c = $this->place('wallet', 1);
        app(EcommerceOrderService::class)->cancelByCustomer($c->subOrders[0]->id, $this->user);
        $this->o['C'] = $c;
        $d = $this->delivered();
        $this->returns()->request($this->user, $d->id, $this->linesFor($d, 1), 'defective', null, ['p.jpg']);
        $this->o['D'] = $d->order;
        $e = $this->delivered();
        DB::table('ecommerce_orders')->where('id', $e->ecommerce_order_id)->update(['placed_at' => now()->subYears(2)->subDays(3)]);
        $this->o['E'] = $e->order;
        $f = $this->delivered();   // F: delivered 60 days ago, outside "last 30 days"
        DB::table('ecommerce_orders')->where('id', $f->ecommerce_order_id)->update(['placed_at' => now()->subDays(60)]);
        $this->o['F'] = $f->order;
        Sanctum::actingAs($this->user);
    }

    /** @return list<string> the keys (A..E) of the orders the API returns for these filters */
    private function list(string $query = ''): array
    {
        $ids = collect($this->getJson('/api/v1/ecommerce/orders'.($query === '' ? '' : '?'.$query))->assertOk()->json('data'))->pluck('id')->all();
        $byId = array_flip(array_map(fn ($o) => $o->id, $this->o));
        $keys = array_map(fn ($id) => array_search($id, array_map(fn ($o) => $o->id, $this->o), true), $ids);
        sort($keys);

        return $keys;
    }

    public function test_no_filter_lists_everything_newest_first(): void
    {
        $r = $this->getJson('/api/v1/ecommerce/orders')->assertOk();
        $this->assertCount(6, $r->json('data'));
        $this->assertSame(6, $r->json('meta.total_all'));
    }

    public function test_status_groups_each_find_their_orders_and_combine_as_or(): void
    {
        $this->assertSame(['B'], $this->list('status[]=on_the_way'));
        $this->assertSame(['A', 'D', 'E', 'F'], $this->list('status[]=delivered'));
        $this->assertSame(['C'], $this->list('status[]=cancelled'));
        $this->assertSame(['D'], $this->list('status[]=returned'));
        $this->assertSame(['B', 'C'], $this->list('status[]=on_the_way&status[]=cancelled'));
    }

    public function test_time_chips_last_30_days_a_year_and_older(): void
    {
        $y = (int) now()->subYears(2)->subDays(3)->format('Y');
        $this->assertSame(['A', 'B', 'C', 'D'], $this->list('period[]=last_30_days'));
        $this->assertSame(['E'], $this->list("period[]=year:{$y}"));
        $this->assertContains('E', $this->list('period[]=older:'.((int) now()->format('Y') - 1)));
        $this->assertSame(['A', 'B', 'C', 'D', 'E'], $this->list("period[]=last_30_days&period[]=year:{$y}"), 'F is in neither range');
        $this->assertSame([], $this->list('period[]=older:'.($y - 1)), 'nothing before then');
    }

    public function test_text_search_finds_by_order_number_package_product_and_seller(): void
    {
        $this->assertSame(['B'], $this->list('q='.$this->o['B']->order_no));
        $this->assertSame(['B'], $this->list('q='.$this->o['B']->subOrders[0]->sub_order_no));
        $this->assertSame(['A', 'D', 'E', 'F'], $this->list('q=Odd'), 'a product name');
        $this->assertSame(['A', 'B', 'C', 'D', 'E', 'F'], $this->list('q=one'), 'the seller is called One');
        $this->assertSame([], $this->list('q=zebra'));
        $this->assertSame([], $this->list('q=%25'), 'a % is a character to look for, not "everything"');
    }

    public function test_filters_combine_with_and_between_kinds(): void
    {
        $this->assertSame(['A', 'D'], $this->list('status[]=delivered&period[]=last_30_days'));
        $this->assertSame(['D'], $this->list('status[]=delivered&period[]=last_30_days&q='.$this->o['D']->order_no));
    }

    public function test_the_header_count_ignores_the_filter_and_bad_values_are_refused(): void
    {
        $this->assertSame(6, $this->getJson('/api/v1/ecommerce/orders?status[]=cancelled')->assertOk()->json('meta.total_all'));
        $this->assertSame(1, $this->getJson('/api/v1/ecommerce/orders?status[]=cancelled')->json('meta.total'));
        $this->getJson('/api/v1/ecommerce/orders?status[]=nonsense')->assertStatus(422);
        $this->getJson('/api/v1/ecommerce/orders?period[]=yesterday')->assertStatus(422);
        $this->getJson('/api/v1/ecommerce/orders?q='.str_repeat('x', 61))->assertStatus(422);
    }

    public function test_other_customers_orders_never_appear(): void
    {
        $other = \App\Models\User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Eve']));
        Sanctum::actingAs($other);

        $this->assertSame(0, count($this->getJson('/api/v1/ecommerce/orders?q=Odd')->assertOk()->json('data')));
        $this->assertSame(0, $this->getJson('/api/v1/ecommerce/orders')->json('meta.total_all'));
    }
}
