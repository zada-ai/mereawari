<?php

namespace Modules\FoodDelivery\Services;

use App\Support\BulkImport\ImportAdapter;
use App\Support\BulkImport\ImportRowException;
use App\Support\BulkImport\UsesPictureArchive;
use Illuminate\Support\Facades\Validator;
use Modules\FoodDelivery\Models\FoodStore;
use Modules\FoodDelivery\Models\MenuCategory;
use Modules\FoodDelivery\Models\MenuItem;
use Modules\FoodDelivery\Models\MenuItemAddon;
use Modules\FoodDelivery\Models\MenuItemVariantGroup;
use Modules\FoodDelivery\Models\MenuItemVariantOption;

/**
 * @group Food-Service-BulkImport
 *
 * Bulk create/update of one branch's menu from a file. Rows are typed: an `item` row holds the dish, `variant` rows
 * (one per option) and `addon` rows (one per add-on) follow it, all tied together by item_name. Items are matched by
 * name (case-insensitive, this branch only). A blank cell keeps the current value; `none` clears optional fields.
 * Variant groups and add-ons are replaced as a whole, but only when the file has variant/addon rows for that item, the
 * same way the portal's customize screen replaces them; an item without such rows keeps what it has. Menu categories are
 * created in the branch when the file names a new one.
 */
class FoodMenuImportAdapter implements ImportAdapter
{
    use UsesPictureArchive;

    public const ROW_TYPES = ['item', 'variant', 'addon'];

    private const FOOD_TYPES = ['veg', 'non_veg', 'egg'];

    private const DISCOUNT_TYPES = ['percentage', 'fixed'];

    private const MAX_GROUPS = 20;

    private const MAX_OPTIONS = 50;

    private const MAX_ADDONS = 50;

    /** @var array<string, list<int>> lower(item name) => item ids (more than one means the name is ambiguous) */
    private array $items = [];

    /** @var array<string, int> lower(category name) => category id */
    private array $categories;

    private int $categoriesCreated = 0;

    /** @var list<array{id: int, url: string|null, key: string}> */
    private array $images = [];

    public function __construct(private readonly FoodStore $store)
    {
        foreach (MenuItem::query()->where('food_store_id', $store->id)->orderBy('id')->get(['id', 'name']) as $item) {
            $this->items[mb_strtolower(trim($item->name))][] = $item->id;
        }
        $this->categories = MenuCategory::query()->where('food_store_id', $store->id)
            ->get(['id', 'name'])->mapWithKeys(fn ($c) => [mb_strtolower(trim($c->name)) => $c->id])->all();
    }

    public function columns(): array
    {
        $yn = ['yes', 'no'];

        return [
            ['name' => 'item_name', 'required' => true, 'type' => 'text', 'description' => 'The dish name. Used to match existing items; every row of one dish repeats it.', 'example' => 'Margherita Pizza'],
            ['name' => 'row_type', 'required' => true, 'type' => 'list', 'allowed' => self::ROW_TYPES, 'description' => 'item = the dish itself, variant = one option of a choice (size, crust...), addon = one extra.', 'example' => 'item'],
            ['name' => 'category', 'required' => false, 'type' => 'text', 'description' => 'Item row. Menu category, created if new. Required when the item is new.', 'example' => 'Pizzas'],
            ['name' => 'description', 'required' => false, 'type' => 'text', 'description' => 'Item row. Optional. Type none to clear it.', 'example' => 'Tomato, mozzarella, basil'],
            ['name' => 'base_price', 'required' => false, 'type' => 'number', 'description' => 'Item row. Price of the plain dish, 0 or more. Required when the item is new. Variant prices are extras added on top.', 'example' => 199],
            ['name' => 'discount', 'required' => false, 'type' => 'number', 'description' => 'Item row. Discount amount, with discount_type. Type none to remove it.', 'example' => 10],
            ['name' => 'discount_type', 'required' => false, 'type' => 'list', 'allowed' => self::DISCOUNT_TYPES, 'description' => 'Item row. percentage (max 100) or fixed (less than base_price). Type none to remove it.', 'example' => 'percentage'],
            ['name' => 'food_type', 'required' => false, 'type' => 'list', 'allowed' => self::FOOD_TYPES, 'description' => 'Item row. veg, non_veg or egg. Required when the item is new.', 'example' => 'veg'],
            ['name' => 'prep_time_mins', 'required' => false, 'type' => 'whole number', 'description' => 'Item row. Minutes to prepare, 1 or more. Type none to clear it.', 'example' => 20],
            ['name' => 'is_available', 'required' => false, 'type' => 'yes/no', 'allowed' => $yn, 'description' => 'Item row. Can be ordered right now? New items default to yes.', 'example' => 'yes'],
            ['name' => 'active', 'required' => false, 'type' => 'yes/no', 'allowed' => $yn, 'description' => 'Item row. Listed on the menu at all? New items default to yes.', 'example' => 'yes'],
            ['name' => 'sort_order', 'required' => false, 'type' => 'whole number', 'description' => 'Item row. Position in the category, lowest first. Default 0.', 'example' => 0],
            ['name' => 'image_url', 'required' => false, 'type' => 'link', 'description' => 'Item row. Optional link to a JPG, PNG, WebP or GIF picture (2 MB at most), downloaded when you import. Leave blank to keep the current picture; type none to remove it.', 'example' => ''],
            ['name' => 'image_file', 'required' => false, 'type' => 'text', 'description' => 'Item row. Name of a picture inside the ZIP of pictures uploaded with this file (for example pizza.jpg). Leave blank to use the picture named exactly like the item (Margherita Pizza.jpg), if there is one.', 'example' => ''],
            ['name' => 'group_name', 'required' => false, 'type' => 'text', 'description' => 'Variant row. The choice this option belongs to (Size, Crust...). On a single variant row, none removes all variant groups from the item.', 'example' => 'Size'],
            ['name' => 'group_required', 'required' => false, 'type' => 'yes/no', 'allowed' => $yn, 'description' => 'Variant row. Must the customer pick one from this group? Default yes. Read from the first row of the group.', 'example' => 'yes'],
            ['name' => 'option_name', 'required' => false, 'type' => 'text', 'description' => 'Variant row. The option (Small, Large...).', 'example' => 'Large'],
            ['name' => 'option_price', 'required' => false, 'type' => 'number', 'description' => 'Variant row. Extra added to base_price, 0 or more. Blank = 0.', 'example' => 60],
            ['name' => 'is_default', 'required' => false, 'type' => 'yes/no', 'allowed' => $yn, 'description' => 'Variant row. Pre-selected option. One per group; the first option is used if none is marked.', 'example' => 'no'],
            ['name' => 'addon_name', 'required' => false, 'type' => 'text', 'description' => 'Addon row. The extra (Extra cheese...). On a single addon row, none removes all add-ons from the item.', 'example' => 'Extra cheese'],
            ['name' => 'addon_price', 'required' => false, 'type' => 'number', 'description' => 'Addon row. Price of one, 0 or more.', 'example' => 30],
            ['name' => 'addon_food_type', 'required' => false, 'type' => 'list', 'allowed' => self::FOOD_TYPES, 'description' => 'Addon row. veg, non_veg or egg. Default veg.', 'example' => 'veg'],
            ['name' => 'max_quantity', 'required' => false, 'type' => 'whole number', 'description' => 'Addon row. Most a customer can add, 1 or more. Default 1.', 'example' => 2],
        ];
    }

    public function exampleRows(): array
    {
        $rows = [
            ['item_name' => 'Margherita Pizza', 'row_type' => 'item', 'category' => 'Pizzas', 'description' => 'Tomato, mozzarella, basil', 'base_price' => 199, 'discount' => 10, 'discount_type' => 'percentage', 'food_type' => 'veg', 'prep_time_mins' => 20, 'is_available' => 'yes', 'active' => 'yes', 'sort_order' => 0],
            ['item_name' => 'Margherita Pizza', 'row_type' => 'variant', 'group_name' => 'Size', 'group_required' => 'yes', 'option_name' => 'Regular', 'option_price' => 0, 'is_default' => 'yes'],
            ['item_name' => 'Margherita Pizza', 'row_type' => 'variant', 'group_name' => 'Size', 'group_required' => 'yes', 'option_name' => 'Large', 'option_price' => 60, 'is_default' => 'no'],
            ['item_name' => 'Margherita Pizza', 'row_type' => 'addon', 'addon_name' => 'Extra cheese', 'addon_price' => 30, 'addon_food_type' => 'veg', 'max_quantity' => 2],
        ];
        $names = array_column($this->columns(), 'name');

        return array_map(fn ($r) => array_map(fn ($n) => $r[$n] ?? '', $names), $rows);
    }

    public function reference(): array
    {
        return [
            'Your menu categories' => MenuCategory::query()->where('food_store_id', $this->store->id)->orderBy('name')->pluck('name')->all(),
            'Row types' => self::ROW_TYPES,
            'Food types' => self::FOOD_TYPES,
            'Discount types' => self::DISCOUNT_TYPES,
        ];
    }

    public function group(array $lines): array
    {
        $units = [];
        foreach ($lines as [$lineNo, $row]) {
            $name = trim($row['item_name'] ?? '');
            if ($name === '') {
                $units[] = ['key' => '', 'lines' => [$lineNo], 'rows' => [$row], 'error' => 'item_name is empty.'];
                continue;
            }
            $lower = mb_strtolower($name);
            $units[$lower] ??= ['key' => $name, 'lines' => [], 'rows' => []];

            $type = strtolower(trim($row['row_type'] ?? ''));
            if (! in_array($type, self::ROW_TYPES, true)) {
                $units[$lower]['error'] ??= "Line $lineNo: row_type must be item, variant or addon.";
            }
            if ($type === 'item') {
                foreach ($units[$lower]['rows'] as $prev) {
                    if (($prev['row_type'] ?? '') === 'item') {
                        $units[$lower]['error'] ??= "Line $lineNo: a second item row for \"$name\" (first on line {$prev['_line']}); one item row per item.";
                    }
                }
            }
            $units[$lower]['lines'][] = $lineNo;
            $units[$lower]['rows'][] = ['row_type' => $type, '_line' => $lineNo] + $row;
        }

        return array_values($units);
    }

    public function apply(array $unit, string $mode): array
    {
        $name = $unit['key'];
        $lower = mb_strtolower($name);
        $ids = $this->items[$lower] ?? [];

        if (count($ids) > 1) {
            throw new ImportRowException(["Several items in this branch are named \"$name\"; rename them in the portal so the file can tell them apart."]);
        }
        $existing = $ids ? MenuItem::query()->where('food_store_id', $this->store->id)->findOrFail($ids[0]) : null;

        if ($existing && $mode === 'create_only') {
            return ['action' => 'skipped', 'message' => 'Already exists (create-only mode).'];
        }
        if (! $existing && $mode === 'update_only') {
            return ['action' => 'skipped', 'message' => 'No item with this name (update-only mode).'];
        }

        $itemRow = collect($unit['rows'])->firstWhere('row_type', 'item');
        $variantRows = array_values(array_filter($unit['rows'], fn ($r) => $r['row_type'] === 'variant'));
        $addonRows = array_values(array_filter($unit['rows'], fn ($r) => $r['row_type'] === 'addon'));

        $errors = [];
        if (! $existing && ! $itemRow) {
            throw new ImportRowException(["There is no item row for \"$name\" and no item with this name exists yet."]);
        }

        [$input, $clear] = $itemRow ? $this->itemCells($itemRow, $errors) : [[], []];
        $this->validateItem($input, $clear, $existing, $errors);
        $groups = $this->parseVariants($variantRows, $errors);
        $addons = $this->parseAddons($addonRows, $errors);
        if ($errors) {
            throw new ImportRowException($errors);
        }

        // Everything below writes; nothing above did.
        $values = $input;
        foreach ($clear as $field) {
            $values[$field] = null;
        }
        $categoryName = $values['category'] ?? null;
        $imageUrl = $values['image_url'] ?? null;
        $clearImage = in_array('image_url', $clear, true);
        // A link wins; otherwise a picture from the ZIP (found by image_file, or named like the item).
        $files = ($imageUrl === null && ! $clearImage) ? $this->archiveFiles((string) ($values['image_file'] ?? ''), [$name]) : [];
        $imageRequested = $imageUrl !== null || $clearImage || $files !== [];
        unset($values['category'], $values['image_url'], $values['image_file']);
        if (array_key_exists('prep_time_mins', $values)) {
            $values['preparation_time_mins'] = $values['prep_time_mins'];
            unset($values['prep_time_mins']);
        }

        if ($existing) {
            if ($categoryName !== null) {
                $values['food_menu_category_id'] = $this->categoryId($categoryName);
            }
            $existing->fill($values);
            $changes = [];
            foreach ($existing->getDirty() as $field => $to) {
                $changes[$field] = ['from' => $existing->getOriginal($field), 'to' => $to];
            }

            $replaceVariants = $groups !== null && $this->variantSignature($groups) !== $this->variantSignature($this->currentGroups($existing));
            $replaceAddons = $addons !== null && $this->addonSignature($addons) !== $this->addonSignature($this->currentAddons($existing));
            if ($replaceVariants) {
                $changes['variants'] = ['from' => $this->variantSignature($this->currentGroups($existing)) ?: 'none', 'to' => $this->variantSignature($groups) ?: 'none'];
            }
            if ($replaceAddons) {
                $changes['addons'] = ['from' => $this->addonSignature($this->currentAddons($existing)) ?: 'none', 'to' => $this->addonSignature($addons) ?: 'none'];
            }
            if ($imageRequested) {
                $changes['image'] = ['from' => $existing->image ? 'current image' : 'none', 'to' => $imageUrl ?? ($files ? 'picture from ZIP: '.$files[0] : 'removed')];
                $this->queueImages($existing->id, $imageUrl, $files, $name);
            }
            if (! $changes) {
                return ['action' => 'unchanged'];
            }

            $existing->save();
            if ($replaceVariants) {
                $this->writeVariants($existing, $groups);
            }
            if ($replaceAddons) {
                $this->writeAddons($existing, $addons);
            }

            return ['action' => 'updated', 'changes' => $changes];
        }

        $item = MenuItem::create($values + [
            'food_store_id' => $this->store->id,
            'name' => $name,
            'food_menu_category_id' => $this->categoryId($categoryName),
            'is_available' => true,
            'active' => true,
            'sort_order' => 0,
            'has_variants' => false,
        ]);
        $this->items[$lower] = [$item->id];
        if ($imageUrl !== null || $files !== []) {
            $this->queueImages($item->id, $imageUrl, $files, $name);
        }
        if ($groups) {
            $this->writeVariants($item, $groups);
        }
        if ($addons) {
            $this->writeAddons($item, $addons);
        }

        return ['action' => 'created'];
    }

    /** @param list<string> $files */
    private function queueImages(int $id, ?string $url, array $files, string $key): void
    {
        foreach ($files ?: [null] as $file) {
            $this->images[] = ['id' => $id, 'url' => $file === null ? $url : null, 'key' => $key] + ($file === null ? [] : ['file' => $file]);
        }
    }

    public function pendingImages(): array
    {
        $images = $this->images;
        $this->images = [];

        return $images;
    }

    public function imageDirectory(): string
    {
        return 'uploads/food/menu-items';
    }

    public function imageExtensions(): array
    {
        return ['jpg', 'png', 'webp', 'gif'];
    }

    public function setImage(int $id, ?string $filename, array $entry = []): ?string
    {
        $item = MenuItem::query()->where('food_store_id', $this->store->id)->find($id);
        if (! $item) {
            return null;
        }
        $old = $item->image;
        $item->image = $filename;
        $item->save();

        return $old;
    }

    public function extraSummary(): array
    {
        return ['categories_created' => $this->categoriesCreated];
    }

    public function export(): array
    {
        $names = array_column($this->columns(), 'name');
        $categories = MenuCategory::query()->where('food_store_id', $this->store->id)->pluck('name', 'id')->all();
        $yn = fn ($v) => $v ? 'yes' : 'no';

        $rows = (function () use ($names, $categories, $yn) {
            $query = MenuItem::query()->where('food_store_id', $this->store->id)->with(['variantGroups.options', 'addons'])->orderBy('id');
            foreach ($query->lazyById(200) as $i) {
                $emit = fn (array $r) => array_map(fn ($n) => $r[$n] ?? '', $names);
                yield $emit([
                    'item_name' => $i->name, 'row_type' => 'item', 'category' => $categories[$i->food_menu_category_id] ?? '',
                    'description' => $i->description, 'base_price' => $i->base_price, 'discount' => $i->discount,
                    'discount_type' => $i->discount_type, 'food_type' => $i->food_type, 'prep_time_mins' => $i->preparation_time_mins,
                    'is_available' => $yn($i->is_available), 'active' => $yn($i->active), 'sort_order' => $i->sort_order,
                ]);
                foreach ($i->variantGroups->sortBy('sort_order') as $g) {
                    foreach ($g->options->sortBy('sort_order') as $o) {
                        yield $emit([
                            'item_name' => $i->name, 'row_type' => 'variant', 'group_name' => $g->name, 'group_required' => $yn($g->is_required),
                            'option_name' => $o->name, 'option_price' => $o->price, 'is_default' => $yn($o->is_default),
                        ]);
                    }
                }
                foreach ($i->addons->sortBy('sort_order') as $a) {
                    yield $emit([
                        'item_name' => $i->name, 'row_type' => 'addon', 'addon_name' => $a->name, 'addon_price' => $a->price,
                        'addon_food_type' => $a->food_type, 'max_quantity' => $a->max_quantity,
                    ]);
                }
            }
        })();

        return [$names, $rows];
    }

    // ------------------------------------------------------------------ item row

    /** @return array{0: array<string, mixed>, 1: list<string>} */
    private function itemCells(array $row, array &$errors): array
    {
        $input = [];
        $clear = [];
        $clearable = ['description', 'discount', 'discount_type', 'prep_time_mins', 'image_url'];
        foreach (['category', 'description', 'base_price', 'discount', 'discount_type', 'food_type', 'prep_time_mins', 'is_available', 'active', 'sort_order', 'image_url', 'image_file'] as $col) {
            $v = trim($row[$col] ?? '');
            if ($v === '') {
                continue;
            }
            if (strtolower($v) === 'none') {
                if (in_array($col, $clearable, true)) {
                    $clear[] = $col;
                    continue;
                }
                if ($col === 'category') {
                    $errors[] = 'category cannot be cleared; type the new value or leave it blank to keep it.';
                    continue;
                }
            }
            $input[$col] = match (true) {
                in_array($col, ['is_available', 'active'], true) => $this->bool($v) ?? $v,
                $col === 'food_type' => $this->foodType($v),
                $col === 'discount_type' => strtolower($v),
                in_array($col, ['prep_time_mins', 'sort_order'], true) && is_numeric($v) && (float) $v == floor((float) $v) => (int) $v,
                default => $v,
            };
        }

        return [$input, $clear];
    }

    private function validateItem(array $input, array $clear, ?MenuItem $existing, array &$errors): void
    {
        $req = $existing ? 'sometimes' : 'required';
        $rules = [
            'category' => "$req|string|max:255",
            'description' => 'sometimes|string|max:20000',
            'base_price' => "$req|numeric|min:0|max:99999999",
            'discount' => 'sometimes|numeric|min:0|max:99999999',
            'discount_type' => 'sometimes|in:'.implode(',', self::DISCOUNT_TYPES),
            'food_type' => "$req|in:".implode(',', self::FOOD_TYPES),
            'prep_time_mins' => 'sometimes|integer|min:1|max:1440',
            'is_available' => 'sometimes|boolean',
            'active' => 'sometimes|boolean',
            'sort_order' => 'sometimes|integer|min:0|max:1000000',
            'image_url' => 'sometimes|url:http,https|max:2000',
            'image_file' => 'sometimes|string|max:1000',
        ];
        $names = array_column($this->columns(), 'name');
        $validator = Validator::make($input, $rules, [], array_combine($names, $names));

        $validator->after(function ($v) use ($input, $clear, $existing) {
            if ($v->errors()->isNotEmpty() || ! array_intersect(['discount', 'discount_type'], array_merge(array_keys($input), $clear))) {
                return;
            }
            $discount = in_array('discount', $clear, true) ? null : ($input['discount'] ?? $existing?->discount);
            $type = in_array('discount_type', $clear, true) ? null : ($input['discount_type'] ?? $existing?->discount_type);
            $price = (float) ($input['base_price'] ?? $existing?->base_price ?? 0);
            if ($discount === null) {
                return;
            }
            if ($type === null) {
                $v->errors()->add('discount_type', 'discount_type is needed when there is a discount (percentage or fixed).');
            } elseif ($type === 'percentage' && (float) $discount > 100) {
                $v->errors()->add('discount', 'discount cannot be more than 100 percent.');
            } elseif ($type === 'fixed' && (float) $discount >= $price) {
                $v->errors()->add('discount', 'a fixed discount must be lower than base_price.');
            }
        });

        foreach ($validator->errors()->all() as $message) {
            $errors[] = $message;
        }
    }

    // ------------------------------------------------------------------ variant and addon rows

    /** @return list<array{name: string, required: bool, options: list<array{name: string, price: float, default: bool}>}>|null null = the file says nothing about variants */
    private function parseVariants(array $rows, array &$errors): ?array
    {
        if (! $rows) {
            return null;
        }
        if (count($rows) === 1 && strtolower(trim($rows[0]['group_name'] ?? '')) === 'none') {
            return [];
        }

        $groups = [];
        foreach ($rows as $row) {
            $line = $row['_line'];
            $g = trim($row['group_name'] ?? '');
            $o = trim($row['option_name'] ?? '');
            if ($g === '' || $o === '') {
                $errors[] = "Line $line: a variant row needs group_name and option_name.";
                continue;
            }
            if (strtolower($g) === 'none') {
                $errors[] = "Line $line: \"none\" removes all variants only when it is the item's single variant row.";
                continue;
            }
            $price = trim($row['option_price'] ?? '');
            if ($price === '') {
                $price = '0';
            }
            if (! is_numeric($price) || (float) $price < 0 || (float) $price > 99999999) {
                $errors[] = "Line $line: option_price must be a number, 0 or more.";
                continue;
            }
            $default = trim($row['is_default'] ?? '') === '' ? false : $this->bool($row['is_default']);
            $required = trim($row['group_required'] ?? '') === '' ? null : $this->bool($row['group_required']);
            if ($default === null || ($required === null && trim($row['group_required'] ?? '') !== '')) {
                $errors[] = "Line $line: is_default and group_required must be yes or no.";
                continue;
            }

            $key = mb_strtolower($g);
            $groups[$key] ??= ['name' => $g, 'required' => $required, 'options' => []];
            $groups[$key]['required'] ??= $required;
            foreach ($groups[$key]['options'] as $existing) {
                if (mb_strtolower($existing['name']) === mb_strtolower($o)) {
                    $errors[] = "Line $line: option \"$o\" appears twice in group \"$g\".";
                    continue 2;
                }
            }
            $groups[$key]['options'][] = ['name' => $o, 'price' => round((float) $price, 2), 'default' => $default];
        }

        $groups = array_values($groups);
        if (count($groups) > self::MAX_GROUPS) {
            $errors[] = 'At most '.self::MAX_GROUPS.' variant groups per item.';
        }
        foreach ($groups as &$group) {
            $group['required'] ??= true;
            if (count($group['options']) > self::MAX_OPTIONS) {
                $errors[] = "Group \"{$group['name']}\" has more than ".self::MAX_OPTIONS.' options.';
            }
            $defaults = count(array_filter($group['options'], fn ($o) => $o['default']));
            if ($defaults > 1) {
                $errors[] = "Group \"{$group['name']}\" has $defaults default options; at most one.";
            } elseif ($defaults === 0 && $group['options']) {
                $group['options'][0]['default'] = true;
            }
        }

        return $groups;
    }

    /** @return list<array{name: string, price: float, type: string, max: int}>|null */
    private function parseAddons(array $rows, array &$errors): ?array
    {
        if (! $rows) {
            return null;
        }
        if (count($rows) === 1 && strtolower(trim($rows[0]['addon_name'] ?? '')) === 'none') {
            return [];
        }

        $addons = [];
        foreach ($rows as $row) {
            $line = $row['_line'];
            $n = trim($row['addon_name'] ?? '');
            $price = trim($row['addon_price'] ?? '');
            if ($n === '' || strtolower($n) === 'none') {
                $errors[] = strtolower($n) === 'none'
                    ? "Line $line: \"none\" removes all add-ons only when it is the item's single addon row."
                    : "Line $line: an addon row needs addon_name.";
                continue;
            }
            if ($price === '' || ! is_numeric($price) || (float) $price < 0 || (float) $price > 99999999) {
                $errors[] = "Line $line: addon_price must be a number, 0 or more.";
                continue;
            }
            $type = trim($row['addon_food_type'] ?? '') === '' ? 'veg' : $this->foodType($row['addon_food_type']);
            if (! in_array($type, self::FOOD_TYPES, true)) {
                $errors[] = "Line $line: addon_food_type must be veg, non_veg or egg.";
                continue;
            }
            $max = trim($row['max_quantity'] ?? '') === '' ? '1' : trim($row['max_quantity']);
            if (! is_numeric($max) || (float) $max != floor((float) $max) || (int) $max < 1 || (int) $max > 100) {
                $errors[] = "Line $line: max_quantity must be a whole number from 1 to 100.";
                continue;
            }
            foreach ($addons as $existing) {
                if (mb_strtolower($existing['name']) === mb_strtolower($n)) {
                    $errors[] = "Line $line: add-on \"$n\" appears twice.";
                    continue 2;
                }
            }
            $addons[] = ['name' => $n, 'price' => round((float) $price, 2), 'type' => $type, 'max' => (int) $max];
        }
        if (count($addons) > self::MAX_ADDONS) {
            $errors[] = 'At most '.self::MAX_ADDONS.' add-ons per item.';
        }

        return $addons;
    }

    // ------------------------------------------------------------------ writes and comparison

    private function writeVariants(MenuItem $item, array $groups): void
    {
        $oldIds = MenuItemVariantGroup::query()->where('food_menu_item_id', $item->id)->pluck('id');
        MenuItemVariantOption::query()->whereIn('food_menu_item_variant_group_id', $oldIds)->delete();
        MenuItemVariantGroup::query()->where('food_menu_item_id', $item->id)->delete();

        foreach ($groups as $gi => $g) {
            $group = MenuItemVariantGroup::create([
                'food_menu_item_id' => $item->id,
                'name' => $g['name'],
                'is_required' => $g['required'],
                'sort_order' => $gi,
            ]);
            foreach ($g['options'] as $oi => $o) {
                MenuItemVariantOption::create([
                    'food_menu_item_variant_group_id' => $group->id,
                    'name' => $o['name'],
                    'price' => $o['price'],
                    'is_default' => $o['default'],
                    'active' => true,
                    'sort_order' => $oi,
                ]);
            }
        }
        $item->update(['has_variants' => $groups !== []]);
    }

    private function writeAddons(MenuItem $item, array $addons): void
    {
        MenuItemAddon::query()->where('food_menu_item_id', $item->id)->delete();
        foreach ($addons as $i => $a) {
            MenuItemAddon::create([
                'food_menu_item_id' => $item->id,
                'name' => $a['name'],
                'price' => $a['price'],
                'food_type' => $a['type'],
                'max_quantity' => $a['max'],
                'sort_order' => $i,
                'active' => true,
            ]);
        }
    }

    private function currentGroups(MenuItem $item): array
    {
        return MenuItemVariantGroup::query()->where('food_menu_item_id', $item->id)->orderBy('sort_order')->orderBy('id')->with(['options'])->get()
            ->map(fn ($g) => [
                'name' => $g->name,
                'required' => (bool) $g->is_required,
                'options' => $g->options->sortBy([['sort_order', 'asc'], ['id', 'asc']])->map(fn ($o) => ['name' => $o->name, 'price' => (float) $o->price, 'default' => (bool) $o->is_default])->values()->all(),
            ])->all();
    }

    private function currentAddons(MenuItem $item): array
    {
        return MenuItemAddon::query()->where('food_menu_item_id', $item->id)->orderBy('sort_order')->orderBy('id')->get()
            ->map(fn ($a) => ['name' => $a->name, 'price' => (float) $a->price, 'type' => $a->food_type, 'max' => (int) $a->max_quantity])->all();
    }

    /** A readable one-line form, also used to tell whether the file changes anything. */
    private function variantSignature(array $groups): string
    {
        return implode(' | ', array_map(fn ($g) => $g['name'].($g['required'] ? '*' : '').': '.implode(', ', array_map(
            fn ($o) => $o['name'].' +'.number_format($o['price'], 2, '.', '').($o['default'] ? ' (default)' : ''), $g['options'])), $groups));
    }

    private function addonSignature(array $addons): string
    {
        return implode(', ', array_map(fn ($a) => $a['name'].' +'.number_format($a['price'], 2, '.', '').' x'.$a['max'].' '.$a['type'], $addons));
    }

    private function categoryId(?string $name): int
    {
        $name = trim((string) $name);
        $lower = mb_strtolower($name);
        if (! isset($this->categories[$lower])) {
            $this->categories[$lower] = MenuCategory::create([
                'food_store_id' => $this->store->id,
                'name' => $name,
                'active' => true,
                'sort_order' => 0,
            ])->id;
            $this->categoriesCreated++;
        }

        return $this->categories[$lower];
    }

    private function bool(string $v): ?bool
    {
        return match (strtolower(trim($v))) {
            'yes', 'y', 'true', '1' => true,
            'no', 'n', 'false', '0' => false,
            default => null,
        };
    }

    private function foodType(string $v): string
    {
        $v = str_replace([' ', '-'], '_', strtolower(trim($v)));

        return $v === 'nonveg' ? 'non_veg' : $v;
    }
}
