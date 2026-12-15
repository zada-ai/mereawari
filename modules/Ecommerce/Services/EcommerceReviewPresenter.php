<?php

namespace Modules\Ecommerce\Services;

use Illuminate\Support\Str;
use Modules\Ecommerce\Models\EcommerceQuestion;
use Modules\Ecommerce\Models\EcommerceReview;

/**
 * @group Ecommerce-Service-ReviewPresenter
 *
 * JSON shapes of reviews and questions. Public shapes show the author as a first name and an initial, never an id.
 */
class EcommerceReviewPresenter
{
    /** @return array<string, mixed> */
    public static function review(EcommerceReview $r, bool $mine = false): array
    {
        $r->loadMissing(['reply', 'user:id,name', 'orderItem']);

        return [
            'id' => $r->id,
            'rating' => $r->rating,
            'title' => $r->title,
            'body' => $r->body,
            'photos' => array_map(fn ($p) => asset('storage/uploads/ecommerce/reviews/'.$p), $r->photos ?? []),
            'author' => self::author($r->user?->name),
            'variant' => $r->orderItem?->variant_label,
            'created_at' => $r->created_at?->toIso8601String(),
            'edited' => $r->edited_at !== null,
            'reply' => $r->reply ? ['body' => $r->reply->body, 'at' => $r->reply->created_at?->toIso8601String()] : null,
        ] + ($mine ? [
            'status' => $r->status,
            'product_id' => $r->ecommerce_product_id,
            'product_name' => $r->product?->name,
            'can_edit' => $r->created_at->gte(now()->subDays(EcommerceReviewService::EDIT_DAYS)),
        ] : []);
    }

    /** @return array<string, mixed> what a seller sees: the review plus the product and what they can do */
    public static function sellerReview(EcommerceReview $r): array
    {
        $r->loadMissing('product:id,name');

        return self::review($r) + [
            'product_id' => $r->ecommerce_product_id,
            'product_name' => $r->product?->name,
            'status' => $r->status,
            'can_reply' => $r->status !== EcommerceReview::HIDDEN && (! $r->reply || $r->reply->created_at->gte(now()->subDays(EcommerceReviewService::EDIT_DAYS))),
        ];
    }

    /** @return array<string, mixed> */
    public static function question(EcommerceQuestion $q, bool $forSeller = false): array
    {
        $q->loadMissing(['user:id,name', 'product:id,name']);

        return [
            'id' => $q->id,
            'question' => $q->question,
            'answer' => $q->answer,
            'author' => self::author($q->user?->name),
            'asked_at' => $q->created_at?->toIso8601String(),
            'answered_at' => $q->answered_at?->toIso8601String(),
        ] + ($forSeller ? ['product_id' => $q->ecommerce_product_id, 'product_name' => $q->product?->name, 'can_answer' => $q->answered_at === null && $q->status === 'published'] : []);
    }

    private static function author(?string $name): string
    {
        $parts = preg_split('/\s+/', trim((string) $name)) ?: [];
        $first = Str::title($parts[0] ?? 'Customer');
        $initial = isset($parts[1]) && $parts[1] !== '' ? ' '.mb_strtoupper(mb_substr($parts[1], 0, 1)).'.' : '';

        return $first.$initial;
    }
}
