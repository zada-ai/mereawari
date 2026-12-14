<?php

namespace Tests\Feature\Food;

use App\Support\BulkImport\BulkImportRunner;
use App\Support\BulkImport\FileReader;
use App\Support\BulkImport\TemplateBuilder;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\FoodDelivery\Models\FoodStore;
use Modules\FoodDelivery\Models\MenuCategory;
use Modules\FoodDelivery\Models\MenuItem;
use Modules\FoodDelivery\Models\MenuItemAddon;
use Modules\FoodDelivery\Models\MenuItemVariantGroup;
use Modules\FoodDelivery\Models\MenuItemVariantOption;
use Modules\FoodDelivery\Services\FoodMenuImportAdapter;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/**
 * Food menu bulk upload: typed item / variant / addon rows tied together by item_name, items matched by name inside
 * one branch, variant groups and add-ons replaced as a whole only when the file has rows for them.
 */
class BulkImportTest extends TestCase
{
    private FoodStore $store;

    private FoodStore $other;

    private array $tmp = [];

    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('food_stores', function ($t) {
            $t->increments('id');
            $t->string('name');
            $t->string('slug')->nullable();
            $t->softDeletes();
            $t->timestamps();
        });
        Schema::create('food_menu_categories', function ($t) {
            $t->increments('id');
            $t->unsignedInteger('food_store_id');
            $t->string('name');
            $t->unsignedInteger('sort_order')->default(0);
            $t->boolean('active')->default(true);
            $t->softDeletes();
            $t->timestamps();
        });
        Schema::create('food_menu_items', function ($t) {
            $t->increments('id');
            $t->unsignedInteger('food_menu_category_id');
            $t->unsignedInteger('food_store_id');
            $t->string('name');
            $t->text('description')->nullable();
            $t->string('image')->nullable();
            $t->decimal('base_price', 10, 2)->default(0);
            $t->decimal('discount', 10, 2)->nullable();
            $t->string('discount_type')->nullable();
            $t->string('food_type')->default('veg');
            $t->boolean('is_available')->default(true);
            $t->unsignedInteger('preparation_time_mins')->nullable();
            $t->unsignedInteger('sort_order')->default(0);
            $t->boolean('active')->default(true);
            $t->boolean('has_variants')->default(false);
            $t->softDeletes();
            $t->timestamps();
        });
        Schema::create('food_menu_item_variant_groups', function ($t) {
            $t->increments('id');
            $t->unsignedInteger('food_menu_item_id');
            $t->string('name');
            $t->boolean('is_required')->default(true);
            $t->unsignedInteger('sort_order')->default(0);
            $t->timestamps();
        });
        Schema::create('food_menu_item_variant_options', function ($t) {
            $t->increments('id');
            $t->unsignedInteger('food_menu_item_variant_group_id');
            $t->string('name');
            $t->decimal('price', 10, 2)->default(0);
            $t->boolean('is_default')->default(false);
            $t->boolean('active')->default(true);
            $t->unsignedInteger('sort_order')->default(0);
            $t->timestamps();
        });
        Schema::create('food_menu_item_addons', function ($t) {
            $t->increments('id');
            $t->unsignedInteger('food_menu_item_id');
            $t->string('name');
            $t->decimal('price', 10, 2)->default(0);
            $t->string('food_type')->default('veg');
            $t->unsignedInteger('max_quantity')->default(1);
            $t->unsignedInteger('sort_order')->default(0);
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        $this->store = FoodStore::unguarded(fn () => FoodStore::create(['name' => 'Main']));
        $this->other = FoodStore::unguarded(fn () => FoodStore::create(['name' => 'Other']));
    }

    protected function tearDown(): void
    {
        foreach ($this->tmp as $f) {
            @unlink($f);
        }
        parent::tearDown();
    }

    private const HEADER = 'item_name,row_type,category,description,base_price,discount,discount_type,food_type,prep_time_mins,is_available,active,sort_order,image_url,image_file,group_name,group_required,option_name,option_price,is_default,addon_name,addon_price,addon_food_type,max_quantity';

    /** Build a row by column name; unspecified columns are blank. */
    private function r(array $cells): string
    {
        return implode(',', array_map(fn ($c) => $this->csvCell((string) ($cells[$c] ?? '')), explode(',', self::HEADER)));
    }

    private function csvCell(string $v): string
    {
        return preg_match('/[",\n]/', $v) ? '"'.str_replace('"', '""', $v).'"' : $v;
    }

    private function item(string $name, array $more = []): string
    {
        return $this->r($more + ['item_name' => $name, 'row_type' => 'item', 'category' => 'Pizzas', 'base_price' => '199', 'food_type' => 'veg']);
    }

    private function opt(string $item, string $group, string $option, string $price = '0', string $default = '', string $required = ''): string
    {
        return $this->r(['item_name' => $item, 'row_type' => 'variant', 'group_name' => $group, 'option_name' => $option, 'option_price' => $price, 'is_default' => $default, 'group_required' => $required]);
    }

    private function addon(string $item, string $name, string $price = '30', string $type = '', string $max = ''): string
    {
        return $this->r(['item_name' => $item, 'row_type' => 'addon', 'addon_name' => $name, 'addon_price' => $price, 'addon_food_type' => $type, 'max_quantity' => $max]);
    }

    private function csv(string ...$rows): string
    {
        return self::HEADER."\n".implode("\n", $rows)."\n";
    }

    private function file(string $content, string $ext = 'csv'): string
    {
        $path = tempnam(sys_get_temp_dir(), 'bulk').'.'.$ext;
        file_put_contents($path, $content);

        return $this->tmp[] = $path;
    }

    private function imp(string $csv, string $mode = 'upsert', bool $apply = true, bool $stop = false, ?FoodStore $store = null): array
    {
        $table = (new FileReader)->read($this->file($csv), 'csv');

        return (new BulkImportRunner)->run(new FoodMenuImportAdapter($store ?? $this->store), $table, $mode, $apply, $stop);
    }

    private function found(string $name, ?FoodStore $store = null): ?MenuItem
    {
        return MenuItem::query()->where('food_store_id', ($store ?? $this->store)->id)->where('name', $name)->first();
    }

    private function body(\Symfony\Component\HttpFoundation\StreamedResponse $response): string
    {
        ob_start();
        $response->sendContent();

        return ob_get_clean();
    }

    private function pizza(): array
    {
        return [
            $this->item('Pizza', ['description' => 'Cheesy', 'prep_time_mins' => '20']),
            $this->opt('Pizza', 'Size', 'Regular', '0', 'yes'),
            $this->opt('Pizza', 'Size', 'Large', '60'),
            $this->opt('Pizza', 'Crust', 'Thin', '0', '', 'no'),
            $this->opt('Pizza', 'Crust', 'Cheese burst', '40'),
            $this->addon('Pizza', 'Extra cheese', '30', 'veg', '2'),
            $this->addon('Pizza', 'Chicken', '50', 'non-veg'),
        ];
    }

    // ------------------------------------------------------------------ create

    public function test_it_creates_an_item_with_its_variants_addons_and_category(): void
    {
        $r = $this->imp($this->csv(...$this->pizza()));

        $this->assertTrue($r['applied']);
        $this->assertSame(1, $r['summary']['created']);
        $this->assertSame(1, $r['summary']['categories_created']);
        $item = $this->found('Pizza');
        $this->assertEquals(199, $item->base_price);
        $this->assertSame(20, $item->preparation_time_mins);
        $this->assertTrue($item->has_variants);
        $this->assertTrue($item->active);
        $this->assertSame('Pizzas', MenuCategory::find($item->food_menu_category_id)->name);

        $groups = MenuItemVariantGroup::where('food_menu_item_id', $item->id)->orderBy('sort_order')->get();
        $this->assertSame(['Size', 'Crust'], $groups->pluck('name')->all());
        $this->assertTrue((bool) $groups[0]->is_required);
        $this->assertFalse((bool) $groups[1]->is_required);
        $size = MenuItemVariantOption::where('food_menu_item_variant_group_id', $groups[0]->id)->orderBy('sort_order')->get();
        $this->assertSame(['Regular', 'Large'], $size->pluck('name')->all());
        $this->assertEquals([0, 60], $size->pluck('price')->map(fn ($p) => (float) $p)->all());
        $this->assertSame([true, false], $size->pluck('is_default')->map(fn ($d) => (bool) $d)->all());

        $addons = MenuItemAddon::where('food_menu_item_id', $item->id)->orderBy('sort_order')->get();
        $this->assertSame(['Extra cheese', 'Chicken'], $addons->pluck('name')->all());
        $this->assertSame([2, 1], $addons->pluck('max_quantity')->map(fn ($m) => (int) $m)->all());
        $this->assertSame(['veg', 'non_veg'], $addons->pluck('food_type')->all());
    }

    public function test_a_group_with_no_default_marked_gets_its_first_option_as_default(): void
    {
        $this->imp($this->csv($this->item('Tea'), $this->opt('Tea', 'Size', 'Cup'), $this->opt('Tea', 'Size', 'Mug', '10')));

        $opts = MenuItemVariantOption::orderBy('id')->get();
        $this->assertSame([true, false], $opts->pluck('is_default')->map(fn ($d) => (bool) $d)->all());
    }

    public function test_two_defaults_in_one_group_is_an_error(): void
    {
        $r = $this->imp($this->csv($this->item('Tea'), $this->opt('Tea', 'Size', 'Cup', '0', 'yes'), $this->opt('Tea', 'Size', 'Mug', '10', 'yes')));

        $this->assertSame(1, $r['summary']['errors']);
        $this->assertNull($this->found('Tea'));
    }

    public function test_rows_of_different_items_can_be_interleaved(): void
    {
        $this->imp($this->csv(
            $this->item('A'), $this->item('B', ['category' => 'Drinks']),
            $this->opt('A', 'Size', 'S'), $this->opt('B', 'Size', 'M'), $this->opt('A', 'Size', 'L', '5'),
        ));

        $this->assertSame(2, MenuItemVariantOption::where('food_menu_item_variant_group_id', MenuItemVariantGroup::where('food_menu_item_id', $this->found('A')->id)->value('id'))->count());
        $this->assertSame(1, MenuItemVariantGroup::where('food_menu_item_id', $this->found('B')->id)->count());
        $this->assertSame(2, MenuCategory::count());
    }

    public function test_item_names_match_ignoring_case_and_categories_are_reused(): void
    {
        $this->imp($this->csv($this->item('Pizza')));
        $r = $this->imp($this->csv($this->r(['item_name' => 'PIZZA', 'row_type' => 'item', 'base_price' => '210', 'category' => ' pizzas '])));

        $this->assertSame(1, $r['summary']['updated']);
        $this->assertSame(0, $r['summary']['categories_created']);
        $this->assertSame(1, MenuItem::count());
        $this->assertEquals(210, $this->found('Pizza')->base_price);
        $this->assertSame('Pizza', $this->found('Pizza')->name);
    }

    public function test_food_type_words_are_normalised(): void
    {
        $this->imp($this->csv($this->item('A', ['food_type' => 'Non-Veg']), $this->item('B', ['food_type' => 'EGG'])));
        $this->assertSame('non_veg', $this->found('A')->food_type);
        $this->assertSame('egg', $this->found('B')->food_type);

        $r = $this->imp($this->csv($this->item('C', ['food_type' => 'vegan'])));
        $this->assertSame(1, $r['summary']['errors']);
    }

    public function test_a_preview_writes_nothing(): void
    {
        $r = $this->imp($this->csv(...$this->pizza()), apply: false);

        $this->assertTrue($r['dry_run']);
        $this->assertSame(1, $r['summary']['created']);
        foreach ([MenuItem::class, MenuCategory::class, MenuItemVariantGroup::class, MenuItemVariantOption::class, MenuItemAddon::class] as $model) {
            $this->assertSame(0, $model::count(), $model);
        }
    }

    // ------------------------------------------------------------------ update and replace rules

    public function test_an_item_row_alone_keeps_the_variants_and_addons_the_item_already_has(): void
    {
        $this->imp($this->csv(...$this->pizza()));
        $r = $this->imp($this->csv($this->r(['item_name' => 'Pizza', 'row_type' => 'item', 'base_price' => '249'])));

        $this->assertSame(1, $r['summary']['updated']);
        $this->assertEquals(249, $this->found('Pizza')->base_price);
        $this->assertSame(2, MenuItemVariantGroup::count());
        $this->assertSame(4, MenuItemVariantOption::count());
        $this->assertSame(2, MenuItemAddon::count());
    }

    public function test_variant_rows_replace_all_groups_and_leave_no_orphan_options(): void
    {
        $this->imp($this->csv(...$this->pizza()));
        $r = $this->imp($this->csv($this->opt('Pizza', 'Size', 'Medium', '20')));

        $this->assertSame(1, $r['summary']['updated']);
        $this->assertSame(['variants'], array_keys($r['rows'][0]['changes']));
        $this->assertSame(['Size'], MenuItemVariantGroup::pluck('name')->all());
        $this->assertSame(['Medium'], MenuItemVariantOption::pluck('name')->all());
        $this->assertSame(2, MenuItemAddon::count(), 'addons untouched');
    }

    public function test_addon_rows_replace_all_addons_and_leave_variants_alone(): void
    {
        $this->imp($this->csv(...$this->pizza()));
        $this->imp($this->csv($this->addon('Pizza', 'Olives', '15')));

        $this->assertSame(['Olives'], MenuItemAddon::pluck('name')->all());
        $this->assertSame(4, MenuItemVariantOption::count());
    }

    public function test_none_on_a_single_variant_or_addon_row_removes_them(): void
    {
        $this->imp($this->csv(...$this->pizza()));
        $this->imp($this->csv($this->r(['item_name' => 'Pizza', 'row_type' => 'variant', 'group_name' => 'none']), $this->r(['item_name' => 'Pizza', 'row_type' => 'addon', 'addon_name' => 'none'])));

        $this->assertSame(0, MenuItemVariantGroup::count());
        $this->assertSame(0, MenuItemVariantOption::count());
        $this->assertSame(0, MenuItemAddon::count());
        $this->assertFalse((bool) $this->found('Pizza')->has_variants);
    }

    public function test_the_same_file_again_changes_nothing(): void
    {
        $this->imp($this->csv(...$this->pizza()));
        $ids = MenuItemVariantOption::pluck('id')->all();
        $r = $this->imp($this->csv(...$this->pizza()));

        $this->assertSame(1, $r['summary']['unchanged']);
        $this->assertSame($ids, MenuItemVariantOption::pluck('id')->all(), 'options were not rewritten');
    }

    public function test_a_changed_option_price_shows_up_as_a_variants_change(): void
    {
        $this->imp($this->csv(...$this->pizza()));
        $changed = $this->pizza();
        $changed[2] = $this->opt('Pizza', 'Size', 'Large', '70');
        $r = $this->imp($this->csv(...$changed), apply: false);

        $this->assertSame(1, $r['summary']['updated']);
        $this->assertStringContainsString('Large +60.00', $r['rows'][0]['changes']['variants']['from']);
        $this->assertStringContainsString('Large +70.00', $r['rows'][0]['changes']['variants']['to']);
    }

    public function test_variant_rows_can_update_an_existing_item_without_an_item_row(): void
    {
        $this->imp($this->csv($this->item('Tea')));
        $r = $this->imp($this->csv($this->opt('Tea', 'Size', 'Cup')));

        $this->assertSame(1, $r['summary']['updated']);
        $this->assertTrue((bool) $this->found('Tea')->has_variants);
        $this->assertEquals(199, $this->found('Tea')->base_price);
    }

    public function test_a_new_item_needs_an_item_row(): void
    {
        $r = $this->imp($this->csv($this->opt('Ghost', 'Size', 'Cup')));

        $this->assertSame(1, $r['summary']['errors']);
        $this->assertStringContainsString('no item row', $r['rows'][0]['errors'][0]);
        $this->assertNull($this->found('Ghost'));
    }

    public function test_blank_keeps_and_none_clears_optional_item_fields(): void
    {
        $this->imp($this->csv($this->item('Tea', ['description' => 'Hot', 'prep_time_mins' => '5', 'discount' => '10', 'discount_type' => 'percentage'])));
        $this->imp($this->csv($this->r(['item_name' => 'Tea', 'row_type' => 'item', 'base_price' => '120'])));
        $t = $this->found('Tea');
        $this->assertSame('Hot', $t->description);
        $this->assertEquals(10, $t->discount);

        $this->imp($this->csv($this->r(['item_name' => 'Tea', 'row_type' => 'item', 'description' => 'none', 'prep_time_mins' => 'none', 'discount' => 'none', 'discount_type' => 'none'])));
        $t = $this->found('Tea');
        $this->assertNull($t->description);
        $this->assertNull($t->preparation_time_mins);
        $this->assertNull($t->discount);
        $this->assertNull($t->discount_type);
    }

    public function test_none_is_refused_for_category_and_required_item_fields(): void
    {
        $this->imp($this->csv($this->item('Tea')));
        $r = $this->imp($this->csv($this->r(['item_name' => 'Tea', 'row_type' => 'item', 'category' => 'none', 'base_price' => 'none'])));

        $this->assertSame(1, $r['summary']['errors']);
        $this->assertSame('Pizzas', MenuCategory::find($this->found('Tea')->food_menu_category_id)->name);
        $this->assertEquals(199, $this->found('Tea')->base_price);
    }

    // ------------------------------------------------------------------ discount rules

    public function test_discount_rules(): void
    {
        $cases = [
            'over100' => ['discount' => '150', 'discount_type' => 'percentage'],
            'fixedTooBig' => ['discount' => '199', 'discount_type' => 'fixed'],
            'noType' => ['discount' => '10'],
            'badType' => ['discount' => '10', 'discount_type' => 'bogus'],
        ];
        foreach ($cases as $name => $cells) {
            $r = $this->imp($this->csv($this->item($name, $cells)));
            $this->assertSame(1, $r['summary']['errors'], $name);
            $this->assertNull($this->found($name), $name);
        }

        $ok = $this->imp($this->csv($this->item('Fine', ['discount' => '50', 'discount_type' => 'fixed'])));
        $this->assertSame(1, $ok['summary']['created']);
    }

    public function test_a_legacy_discount_without_a_type_does_not_block_an_unrelated_update(): void
    {
        $this->imp($this->csv($this->item('Old')));
        MenuItem::query()->where('name', 'Old')->update(['discount' => 20, 'discount_type' => null]);

        $r = $this->imp($this->csv($this->r(['item_name' => 'Old', 'row_type' => 'item', 'description' => 'Fresh'])));

        $this->assertSame(1, $r['summary']['updated']);
    }

    // ------------------------------------------------------------------ errors

    public function test_a_bad_item_is_skipped_whole_and_good_ones_still_save(): void
    {
        $r = $this->imp($this->csv(
            $this->item('Good'),
            $this->item('Bad Addon'), $this->addon('Bad Addon', 'Cheese', 'abc'),
            $this->item('Good2'),
        ));

        $this->assertSame(2, $r['summary']['created']);
        $this->assertSame(1, $r['summary']['errors']);
        $this->assertNull($this->found('Bad Addon'));
        $this->assertSame(0, MenuItemAddon::count());
    }

    public function test_a_failed_item_leaves_no_new_category_behind(): void
    {
        $r = $this->imp($this->csv($this->item('Bad', ['category' => 'Ghost', 'food_type' => 'vegan'])));

        $this->assertSame(1, $r['summary']['errors']);
        $this->assertSame(0, MenuCategory::count());
        $this->assertSame(0, $r['summary']['categories_created']);
    }

    public function test_stop_on_error_writes_nothing(): void
    {
        $r = $this->imp($this->csv($this->item('Good'), $this->item('Bad', ['base_price' => '-5'])), stop: true);

        $this->assertFalse($r['applied']);
        $this->assertSame(0, MenuItem::count());
        $this->assertSame(0, MenuCategory::count());
    }

    public function test_row_structure_errors(): void
    {
        $cases = [
            'two item rows' => [$this->item('X'), $this->item('X')],
            'unknown type' => [$this->r(['item_name' => 'X', 'row_type' => 'dessert'])],
            'blank type' => [$this->r(['item_name' => 'X', 'category' => 'C'])],
            'variant without option' => [$this->item('X'), $this->r(['item_name' => 'X', 'row_type' => 'variant', 'group_name' => 'Size'])],
            'negative option price' => [$this->item('X'), $this->opt('X', 'Size', 'S', '-1')],
            'duplicate option' => [$this->item('X'), $this->opt('X', 'Size', 'S'), $this->opt('X', 'Size', 's', '5')],
            'duplicate addon' => [$this->item('X'), $this->addon('X', 'Cheese'), $this->addon('X', 'cheese')],
            'addon without price' => [$this->item('X'), $this->r(['item_name' => 'X', 'row_type' => 'addon', 'addon_name' => 'Cheese'])],
            'bad max quantity' => [$this->item('X'), $this->addon('X', 'Cheese', '5', '', '0')],
            'bad addon food type' => [$this->item('X'), $this->addon('X', 'Cheese', '5', 'meat')],
            'none mixed with real variants' => [$this->item('X'), $this->r(['item_name' => 'X', 'row_type' => 'variant', 'group_name' => 'none']), $this->opt('X', 'Size', 'S')],
            'missing price and type' => [$this->r(['item_name' => 'X', 'row_type' => 'item', 'category' => 'C'])],
            'empty item name' => [$this->r(['row_type' => 'item', 'category' => 'C', 'base_price' => '5', 'food_type' => 'veg'])],
        ];
        foreach ($cases as $label => $rows) {
            $r = $this->imp($this->csv(...$rows));
            $this->assertSame(1, $r['summary']['errors'], $label);
            $this->assertSame(0, MenuItem::count(), $label);
            $this->assertNotEmpty($r['rows'][0]['errors'], $label);
        }
    }

    public function test_two_existing_items_with_the_same_name_are_never_guessed_between(): void
    {
        $this->imp($this->csv($this->item('Dup')));
        MenuItem::create(['food_store_id' => $this->store->id, 'food_menu_category_id' => 1, 'name' => 'dup', 'base_price' => 5, 'food_type' => 'veg']);

        $r = $this->imp($this->csv($this->r(['item_name' => 'Dup', 'row_type' => 'item', 'base_price' => '300'])));

        $this->assertSame(1, $r['summary']['errors']);
        $this->assertStringContainsString('Several items', $r['rows'][0]['errors'][0]);
        $this->assertEquals(199, MenuItem::query()->where('name', 'Dup')->value('base_price'));
    }

    public function test_modes(): void
    {
        $this->imp($this->csv($this->item('Old')));

        $create = $this->imp($this->csv($this->r(['item_name' => 'Old', 'row_type' => 'item', 'base_price' => '999']), $this->item('New')), 'create_only');
        $this->assertSame(1, $create['summary']['skipped']);
        $this->assertSame(1, $create['summary']['created']);
        $this->assertEquals(199, $this->found('Old')->base_price);

        $update = $this->imp($this->csv($this->r(['item_name' => 'Old', 'row_type' => 'item', 'base_price' => '210']), $this->item('Ghost')), 'update_only');
        $this->assertSame(1, $update['summary']['skipped']);
        $this->assertSame(1, $update['summary']['updated']);
        $this->assertNull($this->found('Ghost'));
    }

    public function test_another_branchs_menu_is_never_touched(): void
    {
        $this->imp($this->csv(...$this->pizza()), store: $this->other);
        $before = [MenuItemVariantOption::count(), MenuItemAddon::count()];

        $r = $this->imp($this->csv($this->item('Pizza', ['base_price' => '1'])));

        $this->assertSame(1, $r['summary']['created']);
        $this->assertSame(1, $r['summary']['categories_created']);
        $this->assertEquals(199, $this->found('Pizza', $this->other)->base_price);
        $this->assertSame($before, [MenuItemVariantOption::count(), MenuItemAddon::count()]);
        $this->assertSame(1, MenuCategory::where('food_store_id', $this->other->id)->count());
    }

    // ------------------------------------------------------------------ files

    public function test_picture_links_belong_to_the_item_row_and_none_removes(): void
    {
        $adapter = new FoodMenuImportAdapter($this->store);
        $run = fn (string $csv) => (new BulkImportRunner)->run($adapter, (new FileReader)->read($this->file($csv), 'csv'), 'upsert', true);

        $run($this->csv($this->item('Pizza', ['image_url' => 'https://cdn.test/p.png']), $this->opt('Pizza', 'Size', 'S')));
        $pending = $adapter->pendingImages();
        $this->assertCount(1, $pending);
        $this->assertSame(['url' => 'https://cdn.test/p.png', 'key' => 'Pizza'], ['url' => $pending[0]['url'], 'key' => $pending[0]['key']]);

        $r = $run($this->csv($this->r(['item_name' => 'Pizza', 'row_type' => 'item', 'image_url' => 'none'])));
        $this->assertSame(1, $r['summary']['updated']);
        $this->assertNull($adapter->pendingImages()[0]['url']);

        $r = $run($this->csv($this->r(['item_name' => 'Pizza', 'row_type' => 'item', 'image_url' => 'ftp://x/y.png'])));
        $this->assertSame(1, $r['summary']['errors']);
        $this->assertSame('uploads/food/menu-items', $adapter->imageDirectory());
    }


    /** An open ZIP of pictures holding files with these names. */
    private function pictureZip(array $names): \App\Support\BulkImport\PictureArchive
    {
        $path = tempnam(sys_get_temp_dir(), 'pics').'.zip';
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        foreach ($names as $name) {
            $zip->addFromString($name, \Tests\Feature\BulkImport\PictureArchiveTest::png());
        }
        $zip->close();
        $this->tmp[] = $path;

        return \App\Support\BulkImport\PictureArchive::open($path);
    }

    public function test_a_zip_picture_named_like_the_item_is_used_and_image_file_can_override(): void
    {
        $adapter = new FoodMenuImportAdapter($this->store);
        $adapter->usePictures($this->pictureZip(['Margherita Pizza.JPG', 'pasta-photo.png', 'Pasta.png']));
        $run = fn (string $csv) => (new BulkImportRunner)->run($adapter, (new FileReader)->read($this->file($csv), 'csv'), 'upsert', true);

        $run($this->csv($this->item('margherita pizza'), $this->item('Pasta', ['image_file' => 'pasta-photo.png']), $this->opt('Pasta', 'Size', 'S')));

        $files = collect($adapter->pendingImages())->mapWithKeys(fn ($e) => [$e['key'] => $e['file']])->all();
        $this->assertSame(['margherita pizza' => 'Margherita Pizza.JPG', 'Pasta' => 'pasta-photo.png'], $files);

        $r = $run($this->csv($this->item('Ghost', ['image_file' => 'ghost.png'])));
        $this->assertSame(1, $r['summary']['errors']);
        $this->assertNull(MenuItem::query()->where('name', 'Ghost')->first());
    }

    public function test_the_export_leaves_image_url_blank(): void
    {
        $this->imp($this->csv($this->item('Pizza')));
        MenuItem::query()->update(['image' => 'abc.png']);

        $csv = $this->body((new TemplateBuilder)->export(new FoodMenuImportAdapter($this->store), 'csv', 'x'));

        $this->assertStringNotContainsString('abc.png', $csv);
        $this->assertStringNotContainsString('http', $csv);
    }

    public function test_a_file_without_item_name_is_refused(): void
    {
        $this->expectException(ValidationException::class);
        $this->imp("name,price\nX,5\n");
    }

    public function test_every_template_imports_and_the_xlsx_has_its_help_sheets(): void
    {
        $adapter = new FoodMenuImportAdapter($this->store);
        $builder = new TemplateBuilder;

        $csv = ltrim($this->body($builder->template($adapter, 'csv', 'x')), "\xEF\xBB\xBF");
        $this->assertStringStartsWith(self::HEADER, $csv);
        $xlsx = $this->file($this->body($builder->template($adapter, 'xlsx', 'x')), 'xlsx');
        $json = $this->file($this->body($builder->template($adapter, 'json', 'x')), 'json');
        $this->assertSame(['Products', 'Instructions', 'Reference'], IOFactory::load($xlsx)->getSheetNames());

        $reads = ['csv' => (new FileReader)->read($this->file($csv), 'csv'), 'xlsx' => (new FileReader)->read($xlsx, 'xlsx'), 'json' => (new FileReader)->read($json, 'json')];
        foreach ($reads as $format => $table) {
            $r = (new BulkImportRunner)->run(new FoodMenuImportAdapter($this->store), $table, 'upsert', false);
            $this->assertSame(1, $r['summary']['created'], $format);
            $this->assertSame(0, $r['summary']['errors'], $format);
        }
    }

    public function test_an_exported_menu_reimports_as_all_unchanged_in_every_format(): void
    {
        $this->imp($this->csv(...$this->pizza(), ...[$this->item('=Weird', ['description' => '+1 deal', 'category' => 'Drinks', 'discount' => '5', 'discount_type' => 'fixed', 'is_available' => 'no'])]));

        foreach (['csv', 'xlsx', 'json'] as $format) {
            $adapter = new FoodMenuImportAdapter($this->store);
            $path = $this->file($this->body((new TemplateBuilder)->export($adapter, $format, 'x')), $format);
            $r = (new BulkImportRunner)->run($adapter, (new FileReader)->read($path, $format), 'upsert', true);

            $this->assertSame(2, $r['summary']['unchanged'], "format $format");
            $this->assertSame(0, $r['summary']['errors'], "format $format");
        }
        $this->assertNotNull($this->found('=Weird'));
        $this->assertSame(4, MenuItemVariantOption::count());
    }

    public function test_formula_like_text_is_marked_safe_in_a_csv_export(): void
    {
        $this->imp($this->csv($this->item('=HYPERLINK("x")')));
        $csv = $this->body((new TemplateBuilder)->export(new FoodMenuImportAdapter($this->store), 'csv', 'x'));

        $this->assertStringContainsString("'=HYPERLINK", $csv);
    }
}
