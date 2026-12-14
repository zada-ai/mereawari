<?php

namespace Modules\Ecommerce\Services;

use Modules\Ecommerce\Models\EcommerceCategory;
use Modules\Ecommerce\Models\EcommerceProduct;
use Modules\Ecommerce\Models\EcommerceStore;

/**
 * @group Ecommerce-Service-Seo
 *
 * What a search engine or a link preview (WhatsApp, Facebook) reads from a marketplace page: title, description,
 * canonical URL, Open Graph image and Product JSON-LD. A crawler has no delivery location, so these come from a
 * zone-free look at what is publicly listed (an approved, active seller; an active product and category). They carry
 * no per-customer data, and the page itself still shows only what the visitor's zone allows.
 */
class EcommerceSeoService
{
    /** @return array<string, mixed> */
    public function home(): array
    {
        $name = $this->siteName();

        return $this->base("{$name} - shop online", "Shop products from local sellers on {$name}, delivered to your door.", url('/ecommerce'), null, 'website');
    }

    /** A page that must stay out of search results (cart, orders, profile, login, filtered lists). */
    public function noindex(string $title, ?string $url = null): array
    {
        return $this->base($title.' | '.$this->siteName(), '', $url ?? url()->current(), null, 'website', robots: 'noindex,nofollow');
    }

    /** @return array<string, mixed>|null */
    public function product(int $id): ?array
    {
        $product = $this->listedProducts()
            ->with(['brand:id,name', 'category:id,name', 'store:id,name', 'variants' => fn ($v) => $v->where('is_active', true)])
            ->find($id);

        if (! $product) {
            return null;
        }

        $variants = $product->variants;
        $price = $variants->min('price');
        $inStock = $variants->contains(fn ($v) => $v->available_qty > 0);
        $description = $this->clip($product->description ?: "{$product->name} from {$product->store?->name}.");
        $url = url('/ecommerce/p/'.$product->id);

        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => $product->name,
            'description' => $description,
            'image' => $product->image_url ? [$product->image_url] : [],
            'sku' => (string) ($variants->first()?->sku ?? $product->id),
            'offers' => [
                '@type' => 'Offer',
                'url' => $url,
                'priceCurrency' => get_settings('currency_code') ?: 'INR',
                'price' => $price !== null ? (string) $price : null,
                'availability' => $inStock ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
            ],
        ];
        if ($product->brand) {
            $schema['brand'] = ['@type' => 'Brand', 'name' => $product->brand->name];
        }
        if ((int) $product->rating_count > 0) {
            $schema['aggregateRating'] = ['@type' => 'AggregateRating', 'ratingValue' => (string) round((float) $product->rating_avg, 1), 'reviewCount' => (int) $product->rating_count];
        }

        return $this->base("{$product->name} | {$this->siteName()}", $description, $url, $product->image_url, 'product', $schema);
    }

    /** @return array<string, mixed>|null */
    public function category(int $id): ?array
    {
        $category = EcommerceCategory::query()->where('active', true)->find($id);
        if (! $category) {
            return null;
        }

        return $this->base("{$category->name} | {$this->siteName()}", "Shop {$category->name} from local sellers on {$this->siteName()}.", url('/ecommerce/c/'.$category->id), $category->image_url ?? null, 'website');
    }

    /** @return array<string, mixed>|null */
    public function seller(int $id): ?array
    {
        $store = EcommerceStore::query()->where('approve', true)->where('active', true)->find($id);
        if (! $store) {
            return null;
        }

        return $this->base("{$store->name} | {$this->siteName()}", "Shop from {$store->name} on {$this->siteName()}.", url('/ecommerce/sellers/'.$store->id), $store->logo_url ?? null, 'website');
    }

    /** @return \Illuminate\Database\Eloquent\Builder<EcommerceProduct> */
    public function listedProducts()
    {
        return EcommerceProduct::query()
            ->where('status', EcommerceProduct::STATUS_ACTIVE)
            ->whereHas('store', fn ($q) => $q->where('approve', true)->where('active', true))
            ->whereHas('variants', fn ($q) => $q->where('is_active', true))
            ->whereHas('category', fn ($q) => $q->where('active', true));
    }

    private function siteName(): string
    {
        // app_name() assumes the setting row exists; a missing row must not take the storefront down.
        return (string) (rescue(fn () => app_name(), null, false) ?: config('app.name'));
    }

    private function clip(string $text, int $max = 160): string
    {
        $text = trim(preg_replace('/\s+/', ' ', strip_tags($text)) ?? '');

        return mb_strlen($text) > $max ? rtrim(mb_substr($text, 0, $max - 1)).'…' : $text;
    }

    /** @return array<string, mixed> */
    private function base(string $title, string $description, string $url, ?string $image, string $type, ?array $schema = null, string $robots = 'index,follow'): array
    {
        return [
            'title' => $title,
            'description' => $description,
            'url' => $url,
            'image' => $image,
            'type' => $type,
            'site_name' => $this->siteName(),
            'robots' => $robots,
            'schema' => $schema,
        ];
    }
}
