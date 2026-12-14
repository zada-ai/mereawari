<?php

namespace Modules\Ecommerce\Console;

use App\Base\Constants\Auth\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Ecommerce\Models\EcommerceBanner;
use Modules\Ecommerce\Models\EcommerceBrand;
use Modules\Ecommerce\Models\EcommerceCategory;
use Modules\Ecommerce\Models\EcommerceProduct;
use Modules\Ecommerce\Models\EcommerceStore;
use Modules\Ecommerce\Models\EcommerceStoreOwner;
use Modules\Ecommerce\Models\EcommerceStoreTiming;
use Modules\Ecommerce\Services\EcommerceProductService;
use Modules\Ecommerce\Services\EcommerceZoneResolver;

/**
 * @group Ecommerce-Command-Seed-Catalog
 *
 * Dev/demo marketplace: four themed seller branches (men's fashion, women's fashion, electronics, kitchenware) with
 * the category tree, brands, banners and products built from the real photos under
 * `Database/Seeders/data/E-commerce/{category-img,logo,store-img,banners,<collection>/...}`.
 *
 * Every folder that holds images is ONE product (its images are the gallery, the first is the cover); the folders above
 * it are the categories, so adding a folder of photos adds a product. Products go through {@see EcommerceProductService},
 * the same path the editors use, so the seed cannot drift from real saves. Images are copied once into the `local` disk
 * (`storage/app/public/uploads/ecommerce/...`, served by the `public/storage` link); running it again creates nothing new.
 *
 * Names are generated (the folders carry no product names): "<brand> <type> <n>", or the folder's own name when it is a
 * real product name ("OnePlus Nord CE6"). Prices, weights and size options come from the category, stable per product.
 */
class SeedEcommerceCatalogCommand extends Command
{
    private const DEMO_BRANCH_PREFIX = 'EDEMO-';

    private const ASSET_BASE = __DIR__.'/../Database/Seeders/data/E-commerce';

    private const IMAGE_EXT = ['png', 'jpg', 'jpeg', 'webp'];

    protected $signature = 'ecommerce:seed-catalog
                            {--email=demo-ecommerce@example.com : Demo seller owner email}
                            {--count=4 : Number of demo seller branches (1-4); collections are shared out between them}
                            {--limit=0 : Most products per collection (0 = every folder of photos)}
                            {--lat= : Base latitude for the demo branches}
                            {--lng= : Base longitude for the demo branches}
                            {--city= : City name for demo branches}
                            {--zone= : Zone id the demo branches belong to (default: the zone that contains their coordinates)}
                            {--fresh : Delete previously seeded EDEMO-* branches (and their products) first}';

    protected $description = 'Seed demo marketplace sellers with categories, brands, banners and photo-backed products';

    /**
     * The collections, in branch order: folder, top-level category, parent category above it (or null), brands,
     * seller branch name, store logo / banner files.
     */
    private const COLLECTIONS = [
        ['dir' => 'mens-collection', 'category' => "Men's Fashion", 'parent' => 'Fashion', 'image' => 'mens-fashion.png', 'brands' => ['Urban Loom', 'Northwind'], 'branch' => "Urban Loom Men's Store"],
        ['dir' => 'womens-collection', 'category' => "Women's Fashion", 'parent' => 'Fashion', 'image' => 'womens-fashions.png', 'brands' => ['Vastra', 'Urban Loom'], 'branch' => "Vastra Women's Boutique"],
        ['dir' => 'electronics', 'category' => 'Electronics', 'parent' => null, 'image' => 'electronics.png', 'brands' => ['SoundPeak', 'TechNova'], 'branch' => 'SoundPeak Electronics'],
        ['dir' => 'kitchenware', 'category' => 'Kitchenware', 'parent' => null, 'image' => 'kitchen-wares.png', 'brands' => ['HomeNest', 'KitchenCraft'], 'branch' => 'HomeNest Kitchen & Home'],
    ];

    /** Electronics folders grouped under a shared sub-category (the photos are a flat list of 14 folders). */
    private const ELECTRONICS_GROUPS = [
        'Audio' => ['Headphones', 'earbuds', 'speaker', 'microphone', 'mp3 Player'],
        'Accessories' => ['charger', 'power bank', 'screen protector', 'Usb'],
        'Mobiles & Computers' => ['mobilephone', 'Tablets', 'laptop', 'smart watch', 'camera'],
    ];

    /** Category photo by (lower-case) category name. */
    private const CATEGORY_IMAGES = [
        'fashion' => 'fashion.png', 'audio' => 'electronics-audio.png', 'accessories' => 'electronics-acessories.png',
        'drinkware' => 'kitchen-drinkware.png', 'storageware' => 'kitchen-storage.png', 'perfume' => 'perfumes.png',
    ];

    /** Folder names that read badly as they are (lower-case folder => category name). */
    private const NAMES = ['kitchentools-utensils' => 'Kitchen Tools & Utensils', 'mobilephone' => 'Mobile Phones', 'pants&jeans' => 'Pants & Jeans', 'wallet&belt' => 'Wallet & Belt'];

    private const WORDS = ['prefume' => 'perfume', 'sleet' => 'sleeve', 'tshirt' => 't-shirt', 'tshirts' => 't-shirts', 'hoody' => 'hoodie', 'kitchentool' => 'kitchen tool', 'wears' => 'wear', 'sunglass' => 'sunglasses', 'footwears' => 'footwear', 'usb' => 'USB', 'mp3' => 'MP3'];

    public function handle(EcommerceProductService $products): int
    {
        if ($this->option('fresh')) {
            $this->purge($products);
        }

        $count = min(4, max(1, (int) $this->option('count')));
        $limit = max(0, (int) $this->option('limit'));

        $email = (string) $this->option('email');
        $user = User::query()->where('email', $email)->first();
        if (! $user) {
            $user = User::create([
                'name' => 'Demo Seller',
                'email' => $email,
                'mobile' => '9999900011',
                'password' => bcrypt('password'),
                'active' => true,
            ]);
        }
        // The seller-portal login requires this role.
        if (! $user->hasRole(Role::STORE_OWNER)) {
            $user->attachRole(Role::STORE_OWNER);
        }

        EcommerceStoreOwner::query()->updateOrCreate(
            ['user_id' => $user->id],
            ['company_name' => 'Demo Marketplace Seller', 'approve' => true, 'active' => true, 'status' => 'approved']
        );

        $stores = [];
        for ($i = 0; $i < $count; $i++) {
            $stores[$i] = $this->seedBranch($user->id, $i);
        }

        $made = 0;
        $categoryCount = 0;
        foreach (self::COLLECTIONS as $index => $collection) {
            $store = $stores[$index % $count];
            $found = $this->scan(self::ASSET_BASE.'/'.$collection['dir'], $collection);
            if ($found === []) {
                $this->warn("No photos found for {$collection['dir']}; skipping it.");

                continue;
            }
            $found = $limit > 0 ? $this->spread($found, $limit) : $found;
            $brands = collect($collection['brands'])->map(fn ($name) => EcommerceBrand::query()->firstOrCreate(['name' => $name])->id)->values();
            $tree = [];
            foreach ($found as $n => $product) {
                $categoryId = $this->categoryFor($collection, $product['categories'], $tree);
                $made += $this->seedProduct($products, $store, $product, $categoryId, (int) $brands[$n % $brands->count()], $collection['brands'][$n % count($collection['brands'])], $index);
            }
            $categoryCount += count($tree);
        }

        $banners = $this->seedBanners();
        $this->tuneCategories();

        $this->info("Seeded {$count} demo branch(es), {$made} new product(s), {$categoryCount} categories and {$banners} banner(s).");
        $this->line("Seller login: {$email} / password");

        return self::SUCCESS;
    }

    // ------------------------------------------------------------------ the photos

    /**
     * Every folder of photos under a collection is a product.
     *
     * @return list<array{key: string, leaf: string, categories: list<string>, images: list<string>}>
     */
    private function scan(string $root, array $collection): array
    {
        if (! is_dir($root)) {
            return [];
        }
        $out = [];
        $walk = function (string $dir, array $path) use (&$walk, &$out, $collection) {
            $entries = array_values(array_filter(scandir($dir), fn ($e) => $e[0] !== '.'));
            natsort($entries);
            $images = [];
            $dirs = [];
            foreach ($entries as $e) {
                if (is_dir($dir.'/'.$e)) {
                    $dirs[] = $e;
                } elseif (in_array(strtolower(pathinfo($e, PATHINFO_EXTENSION)), self::IMAGE_EXT, true)) {
                    $images[] = $dir.'/'.$e;
                }
            }
            if ($images !== [] && $dirs === []) {
                $leaf = array_pop($path);
                $out[] = ['key' => $collection['dir'].'/'.implode('/', [...$path, $leaf]), 'leaf' => $leaf, 'categories' => $path, 'images' => $images];

                return;
            }
            foreach ($dirs as $d) {
                $walk($dir.'/'.$d, [...$path, $d]);
            }
        };
        $walk($root, []);

        return $out;
    }

    /** Take [$limit] products spread over the categories, not just the first ones. */
    private function spread(array $found, int $limit): array
    {
        $byCategory = [];
        foreach ($found as $p) {
            $byCategory[implode('/', $p['categories'])][] = $p;
        }
        $out = [];
        while (count($out) < $limit && $byCategory !== []) {
            foreach ($byCategory as $k => &$list) {
                $out[] = array_shift($list);
                if ($list === []) {
                    unset($byCategory[$k]);
                }
                if (count($out) >= $limit) {
                    break;
                }
            }
            unset($list);
        }

        return $out;
    }

    /**
     * The category for a product's folders (created once, remembered in [$tree]). A folder named like a product
     * ("jean-1") is not a category: its products sit in the category above it.
     *
     * @param  list<string>  $folders
     * @param  array<string, int>  $tree
     */
    private function categoryFor(array $collection, array $folders, array &$tree): int
    {
        $parentId = null;
        $key = '';
        if ($collection['parent']) {
            $parentId = $this->category($collection['parent'], null, self::CATEGORY_IMAGES[strtolower($collection['parent'])] ?? null, $tree, 'P:'.$collection['parent']);
            $key = 'P:'.$collection['parent'];
        }
        $parentId = $this->category($collection['category'], $parentId, $collection['image'], $tree, $key.'/'.$collection['category']);
        $key .= '/'.$collection['category'];

        if ($collection['dir'] === 'electronics' && $folders !== []) {
            foreach (self::ELECTRONICS_GROUPS as $group => $members) {
                if (in_array($folders[0], $members, true)) {
                    $parentId = $this->category($group, $parentId, self::CATEGORY_IMAGES[strtolower($group)] ?? null, $tree, $key.'/'.$group);
                    $key .= '/'.$group;
                    break;
                }
            }
        }

        foreach ($folders as $folder) {
            if (preg_match('/\d+$/', $folder)) {
                break;   // "jean-1": a product-like folder, not a category
            }
            $name = $this->pretty($folder);
            $image = self::CATEGORY_IMAGES[strtolower($name)] ?? ($collection['dir'] === 'womens-collection' && strtolower($name) === 'footwear' ? 'women-footwears.png' : null);
            $parentId = $this->category($name, $parentId, $image, $tree, $key.'/'.$name);
            $key .= '/'.$name;
        }

        return $parentId;
    }

    private function category(string $name, ?int $parentId, ?string $image, array &$tree, string $key): int
    {
        if (isset($tree[$key])) {
            return $tree[$key];
        }
        $category = EcommerceCategory::query()->firstOrCreate(['name' => $name, 'parent_id' => $parentId], ['sort_order' => count($tree)]);
        if ($image && ! $category->image) {
            $category->update(['image' => $this->asset('category-img/'.$image, 'categories', 'cat-'.Str::slug($name).'.'.pathinfo($image, PATHINFO_EXTENSION))]);
        }

        return $tree[$key] = $category->id;
    }

    // ------------------------------------------------------------------ products

    /** @return int 1 when a product was created, 0 when it already existed */
    private function seedProduct(EcommerceProductService $service, EcommerceStore $store, array $p, int $categoryId, int $brandId, string $brandName, int $collectionIndex): int
    {
        [$name, $kind] = $this->nameAndKind($p);
        $name = ($kind['named'] ? '' : $brandName.' ').$name;
        if (EcommerceProduct::query()->where('ecommerce_store_id', $store->id)->where('name', $name)->exists()) {
            return 0;
        }

        $seed = crc32($p['key']);
        $price = $kind['min'] + ($seed % max(1, intdiv($kind['max'] - $kind['min'], 10) + 1)) * 10;
        $compare = $seed % 3 === 0 ? (int) (round($price * 1.25 / 10) * 10) : null;
        $options = $kind['options'];
        $code = strtoupper(Str::limit(preg_replace('/[^A-Za-z0-9]/', '', $kind['sku']), 4, '')).str_pad((string) ($seed % 10000), 4, '0', STR_PAD_LEFT);

        $variants = [];
        foreach ($this->combinations($options) as $combo) {
            $variants[] = [
                'sku' => strtoupper('E'.($store->id).'-'.$code.($combo ? '-'.implode('-', array_map(fn ($v) => strtoupper(substr(preg_replace('/\W/', '', $v), 0, 3)), $combo)) : '')),
                'price' => $price,
                'compare_at_price' => $compare,
                'stock_qty' => 15 + ($seed % 40),
                'options' => $combo,
            ];
        }

        $product = $service->save($store, $service->validate([
            'category_id' => $categoryId,
            'brand_id' => $brandId,
            'name' => $name,
            'description' => $name.' — a demo listing for the marketplace.',
            'status' => 'active',
            'weight_grams' => $kind['grams'],
            'options' => $options,
            'variants' => $variants,
            'specs' => [['name' => 'Collection', 'value' => self::COLLECTIONS[$collectionIndex]['category']]],
        ], $store));

        foreach ($p['images'] as $i => $file) {
            $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
            $filename = 'demo-'.$product->id.'-'.($i + 1).'.'.$ext;
            if ($this->put($file, 'products', $filename)) {
                $product->images()->create(['path' => $filename, 'sort_order' => $i]);
                if (! $product->image) {
                    $product->update(['image' => $filename]);
                }
            }
        }

        return 1;
    }

    /**
     * A display name and the kind of goods (price range, weight, size options) from the folder names.
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function nameAndKind(array $p): array
    {
        $leaf = $p['leaf'];
        $context = strtolower(implode(' ', [...$p['categories'], $leaf]));
        $kind = $this->kind($context);

        // A folder that is already a product name ("OnePlus Nord CE6", "Windows Laptop") keeps it.
        if (preg_match('/\s/', $leaf) && preg_match('/[A-Z].*[A-Z]/', $leaf) && ! preg_match('/[a-z]\d+$/', $leaf)) {
            $kind['named'] = true;

            return [$this->pretty($leaf), $kind];
        }
        $kind['named'] = false;

        // "cap-3", "kurta1", "7": a type and a number. The type is the folder's own word, or the folder above it.
        $number = preg_match('/(\d+)$/', $leaf, $m) ? $m[1] : '';
        $word = trim(preg_replace('/[-_\s]*\d+$/', '', $leaf));
        if ($word === '') {
            $parent = (string) (end($p['categories']) ?: 'Item');
            if (preg_match('/(\d+)$/', $parent, $pm)) {
                $number = $pm[1].'.'.$number;   // jean-2 / 3 => "Jean 2.3"
            }
            $word = trim(preg_replace('/[-_\s]*\d+$/', '', $parent)) ?: 'Item';
        }
        if (strlen($word) <= 2) {
            $word = (string) (end($p['categories']) ?: 'Item');   // "cs-5" in Cotton Sarees
            $word = rtrim($this->pretty($word), 's');
        }

        return [trim($this->pretty($word).' '.$number), $kind];
    }

    /** @return array<string, mixed> */
    private function kind(string $c): array
    {
        $sizes = ['name' => 'Size', 'values' => ['S', 'M', 'L', 'XL']];
        $shoes = ['name' => 'Size', 'values' => ['6', '7', '8', '9', '10']];
        $colour = ['name' => 'Colour', 'values' => ['Black', 'White']];
        $rules = [
            // keywords, min, max, grams, options, sku
            [['shoe', 'slipper', 'flip', 'sandal', 'jute', 'footwear'], 799, 2999, 700, [$shoes], 'SHOE'],
            [['saree'], 1299, 4999, 600, [], 'SARE'],
            [['kurta', 'kurti', 'ethnic', 'crop', 'shirt', 't-shirt', 'tshirt', 'hood', 'short', 'pant', 'jean', 'cargo', 'track', 'sleeve', 'zip'], 499, 2299, 350, [$sizes], 'WEAR'],
            [['handbag'], 899, 3499, 600, [], 'BAG'],
            [['wallet', 'belt'], 399, 1499, 200, [], 'WLT'],
            [['watch'], 999, 5999, 150, [], 'WTCH'],
            [['cap', 'sunglass'], 299, 1499, 120, [], 'ACC'],
            [['prefume', 'perfume'], 499, 2499, 250, [], 'PERF'],
            [['headphone', 'earbud', 'speaker', 'microphone', 'mp3'], 699, 5999, 300, [$colour], 'AUD'],
            [['mobile', 'phone'], 8999, 34999, 250, [], 'PHON'],
            [['tablet'], 9999, 29999, 500, [], 'TAB'],
            [['laptop'], 29999, 79999, 1800, [], 'LAP'],
            [['camera'], 4999, 39999, 600, [], 'CAM'],
            [['charger', 'power bank', 'usb', 'screen protector'], 199, 1999, 150, [], 'ACCS'],
            [['cookware'], 599, 3499, 1500, [], 'COOK'],
            [['bottle', 'tumbler', 'jug', 'glass', 'cup', 'drinkware'], 199, 1299, 400, [], 'DRNK'],
            [['container', 'lunch', 'oil', 'storage'], 249, 1499, 500, [], 'STOR'],
            [['plate', 'bowl', 'dinner', 'tray', 'fork', 'spoon', 'tableware'], 199, 2499, 900, [], 'TBLE'],
        ];
        foreach ($rules as [$words, $min, $max, $grams, $options, $sku]) {
            foreach ($words as $w) {
                if (str_contains($w, ' ') ? str_contains($c, $w) : $this->hasWord($c, $w)) {
                    return ['min' => $min, 'max' => $max, 'grams' => $grams, 'options' => $options, 'sku' => $sku, 'named' => false];
                }
            }
        }

        return ['min' => 299, 'max' => 1999, 'grams' => 400, 'options' => [], 'sku' => 'ITEM', 'named' => false];
    }

    /** True when a word of [$context] starts with [$keyword] ("shirts" has "shirt"; "microphone" does not have "crop"). */
    private function hasWord(string $context, string $keyword): bool
    {
        foreach (preg_split('/[^a-z0-9]+/', $context) ?: [] as $token) {
            if ($token !== '' && str_starts_with($token, $keyword)) {
                return true;
            }
        }

        return false;
    }

    private function pretty(string $folder): string
    {
        if (isset(self::NAMES[strtolower($folder)])) {
            return self::NAMES[strtolower($folder)];
        }
        $text = preg_replace('/t[-_ ]?shirt(s?)/i', 'T~shirt$1', $folder);
        $text = str_replace(['-', '_'], ' ', $text);
        $text = preg_replace('/\s*&\s*/', ' & ', $text);
        $words = preg_split('/\s+/', trim($text)) ?: [];
        $words = array_map(function (string $w) {
            $lower = strtolower($w);
            if (isset(self::WORDS[$lower])) {
                return self::WORDS[$lower];
            }

            return ctype_upper($w) || preg_match('/[A-Z].*[A-Z]|\d/', $w) ? $w : ucfirst($lower);
        }, $words);

        return implode(' ', array_map(fn ($w) => str_contains($w, '~') ? implode('-', array_map('ucfirst', explode('~', $w))) : ucfirst($w), $words));
    }

    /** Footwear and electronics carry their own commission and return rules, as before. */
    private function tuneCategories(): void
    {
        EcommerceCategory::query()->whereIn('name', ['Footwear', 'Footwears', 'Shoes', 'Slippers'])->update(['commission_percent' => 12, 'return_window_days' => 10]);
        EcommerceCategory::query()->where('name', 'Electronics')->whereNull('parent_id')->update(['commission_percent' => 6]);
    }

    // ------------------------------------------------------------------ banners and files

    private function seedBanners(): int
    {
        $dir = self::ASSET_BASE.'/banners';
        if (! is_dir($dir)) {
            return 0;
        }
        $files = array_values(array_filter(scandir($dir), fn ($f) => in_array(strtolower(pathinfo($f, PATHINFO_EXTENSION)), self::IMAGE_EXT, true)));
        natsort($files);
        $made = 0;
        foreach ($files as $i => $file) {
            $name = 'demo-banner-'.$file;
            if (EcommerceBanner::query()->where('image', $name)->exists()) {
                continue;
            }
            if ($this->put($dir.'/'.$file, 'banners', $name)) {
                EcommerceBanner::query()->create(['title' => 'Demo banner '.($i + 1), 'image' => $name, 'link_type' => 'none', 'sort_order' => $i, 'active' => true]);
                $made++;
            }
        }

        return $made;
    }

    /** A bundled photo copied to the public disk once; returns the stored file name, or null when the source is missing. */
    private function asset(string $relative, string $directory, string $filename): ?string
    {
        return $this->put(self::ASSET_BASE.'/'.$relative, $directory, $filename) ? $filename : null;
    }

    private function put(string $source, string $directory, string $filename): bool
    {
        if (! is_file($source)) {
            $this->warn('Seed photo missing, skipped: '.basename($source));

            return false;
        }
        $disk = Storage::disk('local');
        $path = "uploads/ecommerce/{$directory}/{$filename}";
        if (! $disk->exists($path)) {
            $disk->put($path, file_get_contents($source));
        }

        return true;
    }

    private function seedBranch(int $userId, int $index): EcommerceStore
    {
        $branchCode = self::DEMO_BRANCH_PREFIX.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT);
        $name = self::COLLECTIONS[$index % count(self::COLLECTIONS)]['branch'];
        $lat = (float) ($this->option('lat') ?: 12.9716) + $index * 0.005;
        $lng = (float) ($this->option('lng') ?: 77.5946) + $index * 0.005;
        $city = (string) ($this->option('city') ?: 'Bengaluru');
        $existing = EcommerceStore::withTrashed()->where('branch_code', $branchCode)->first();
        // A seller outside every zone is never shown to customers, so the demo branches are placed in one.
        $zoneId = (string) $this->option('zone') ?: app(EcommerceZoneResolver::class)->zoneIdFor($lat, $lng);
        if (! $zoneId) {
            $this->warn("No zone contains {$lat},{$lng}: {$name} will NOT show in the app. Re-run with --lat/--lng inside a zone, or --zone=<id>.");
        }

        $store = EcommerceStore::query()->updateOrCreate(
            ['branch_code' => $branchCode],
            [
                'user_id' => $userId,
                'name' => $name,
                'slug' => $existing?->slug ?? EcommerceStore::uniqueSlug($name),
                'description' => 'Demo marketplace seller.',
                'logo' => $this->asset('logo/'.(($index % 6) + 1).'.png', 'stores', 'demo-logo-'.(($index % 6) + 1).'.png'),
                'banner' => $this->asset('store-img/store-img-'.(($index % 10) + 1).'.png', 'stores', 'demo-store-'.(($index % 10) + 1).'.png'),
                'address' => 'MG Road, '.$city,
                'city' => $city,
                'latitude' => $lat,
                'longitude' => $lng,
                'handling_fee' => $index === 0 ? 0 : 20,
                'free_shipping_threshold' => $index === 0 ? 999 : null,
                'preparation_time_mins' => 240,
                'approve' => true,
                'active' => true,
                'is_open' => true,
                'status' => 'approved',
                'zone_id' => $zoneId ?: ($existing?->zone_id),
                'service_location_id' => $zoneId ? (\App\Models\Admin\Zone::query()->whereKey($zoneId)->value('service_location_id') ?: $existing?->service_location_id) : $existing?->service_location_id,
            ]
        );

        foreach (EcommerceStoreTiming::demoWeek() as $day) {
            EcommerceStoreTiming::query()->updateOrCreate(
                ['ecommerce_store_id' => $store->id, 'day_of_week' => $day['day_of_week']],
                $day
            );
        }

        return $store;
    }

    /**
     * Cartesian product of the option values.
     *
     * @param  array<int, array{name: string, values: array<int, string>}>  $options
     * @return array<int, array<int, string>>
     */
    private function combinations(array $options): array
    {
        $combos = [[]];
        foreach ($options as $option) {
            $next = [];
            foreach ($combos as $combo) {
                foreach ($option['values'] as $value) {
                    $next[] = [...$combo, $value];
                }
            }
            $combos = $next;
        }

        return $combos;
    }

    private function purge(EcommerceProductService $products): void
    {
        EcommerceStore::withTrashed()->where('branch_code', 'like', self::DEMO_BRANCH_PREFIX.'%')->get()->each(function (EcommerceStore $store) use ($products) {
            EcommerceProduct::query()->where('ecommerce_store_id', $store->id)->get()->each(fn ($p) => $products->delete($p));
            $store->forceDelete();
        });
    }
}
