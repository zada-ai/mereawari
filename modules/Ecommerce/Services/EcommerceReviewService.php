<?php

namespace Modules\Ecommerce\Services;

use App\Jobs\Notifications\SendPushNotification;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Ecommerce\Enums\EcommerceSubOrderStatus;
use Modules\Ecommerce\Exceptions\EcommerceOrderException;
use Modules\Ecommerce\Models\EcommerceProduct;
use Modules\Ecommerce\Models\EcommerceQuestion;
use Modules\Ecommerce\Models\EcommerceReview;
use Modules\Ecommerce\Models\EcommerceReviewReply;
use Modules\Ecommerce\Models\EcommerceStore;
use Modules\Ecommerce\Models\EcommerceSubOrderItem;

/**
 * @group Ecommerce-Service-Review
 *
 * Reviews and product questions.
 *   - Only a customer with a DELIVERED order line may review it, once, within 90 days of delivery; editable for 7 days.
 *   - Reviews publish at once. Text with a phone number, a link or a banned word waits (flagged) for an admin; three
 *     reports hide a review the same way. Hidden and flagged reviews count nowhere and are only visible to their author.
 *   - A seller answers a review once and may edit that answer for 7 days.
 *   - Product and store averages are recounted from published reviews inside the same transaction as every change.
 *   - A question is public once the seller has answered it (unanswered ones stay in the seller's inbox).
 */
class EcommerceReviewService
{
    public const EDIT_DAYS = 7;

    public const WRITE_DAYS = 90;

    public const REPORTS_TO_HIDE = 3;

    // ------------------------------------------------------------------ eligibility

    /** @return \Illuminate\Support\Collection<int, EcommerceSubOrderItem> order lines the customer may still review */
    public function reviewable(User $user)
    {
        return EcommerceSubOrderItem::query()
            ->whereHas('subOrder', fn ($s) => $s->where('status', EcommerceSubOrderStatus::Delivered->value)->where('delivered_at', '>=', now()->subDays(self::WRITE_DAYS))
                ->whereHas('order', fn ($o) => $o->where('user_id', $user->id)))
            ->whereNotNull('ecommerce_product_id')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('ecommerce_reviews')->whereColumn('ecommerce_reviews.ecommerce_sub_order_item_id', 'ecommerce_sub_order_items.id'))
            ->with('subOrder:id,sub_order_no,delivered_at')->orderByDesc('id')->get();
    }

    // ------------------------------------------------------------------ the customer's review

    /** @param  array<int, string>  $photos stored file names */
    public function create(User $user, int $itemId, int $rating, ?string $title, ?string $body, array $photos = []): EcommerceReview
    {
        $this->checkRating($rating);

        $review = DB::transaction(function () use ($user, $itemId, $rating, $title, $body, $photos) {
            $item = EcommerceSubOrderItem::query()->whereKey($itemId)->with(['subOrder.order'])->lockForUpdate()->first();
            if (! $item || ! $item->subOrder || $item->subOrder->order->user_id !== $user->id) {
                throw new EcommerceOrderException('not_found', 'Order item not found.', 404);
            }
            if ($item->subOrder->status !== EcommerceSubOrderStatus::Delivered) {
                throw new EcommerceOrderException('not_delivered', 'You can review an item once it has been delivered.', 409);
            }
            if (! $item->subOrder->delivered_at || $item->subOrder->delivered_at->lt(now()->subDays(self::WRITE_DAYS)) || ! $item->ecommerce_product_id) {
                throw new EcommerceOrderException('review_closed', 'The time to review this item has passed.', 409);
            }
            if (EcommerceReview::query()->where('ecommerce_sub_order_item_id', $itemId)->exists()) {
                throw new EcommerceOrderException('already_reviewed', 'You have already reviewed this item.', 409);
            }

            $title = $this->clean($title, 120);
            $body = $this->clean($body, 2000);
            $review = EcommerceReview::query()->create([
                'ecommerce_sub_order_item_id' => $itemId,
                'ecommerce_product_id' => $item->ecommerce_product_id,
                'ecommerce_store_id' => $item->subOrder->ecommerce_store_id,
                'user_id' => $user->id,
                'rating' => $rating,
                'title' => $title,
                'body' => $body,
                'photos' => array_slice(array_values($photos), 0, 3) ?: null,
                'status' => $this->suspicious($title.' '.$body) ? EcommerceReview::FLAGGED : EcommerceReview::PUBLISHED,
            ]);
            $this->recount($review->ecommerce_product_id, $review->ecommerce_store_id);

            return $review;
        });

        if ($review->status === EcommerceReview::PUBLISHED) {
            $this->pushStore($review->ecommerce_store_id, 'New review', "A customer rated a product {$review->rating}★.", ['type' => 'review_new', 'review_id' => (string) $review->id]);
        }

        return $review->fresh('reply');
    }

    public function update(User $user, int $reviewId, int $rating, ?string $title, ?string $body): EcommerceReview
    {
        $this->checkRating($rating);

        return DB::transaction(function () use ($user, $reviewId, $rating, $title, $body) {
            $review = $this->mine($user, $reviewId);
            if ($review->created_at->lt(now()->subDays(self::EDIT_DAYS))) {
                throw new EcommerceOrderException('edit_closed', 'A review can be changed for '.self::EDIT_DAYS.' days.', 409);
            }
            $title = $this->clean($title, 120);
            $body = $this->clean($body, 2000);
            $status = $review->status === EcommerceReview::HIDDEN ? EcommerceReview::HIDDEN : ($this->suspicious($title.' '.$body) ? EcommerceReview::FLAGGED : ($review->report_count >= self::REPORTS_TO_HIDE ? EcommerceReview::FLAGGED : EcommerceReview::PUBLISHED));
            $review->update(['rating' => $rating, 'title' => $title, 'body' => $body, 'status' => $status, 'edited_at' => now()]);
            $this->recount($review->ecommerce_product_id, $review->ecommerce_store_id);

            return $review->fresh('reply');
        });
    }

    public function delete(User $user, int $reviewId): void
    {
        DB::transaction(function () use ($user, $reviewId) {
            $review = $this->mine($user, $reviewId);
            EcommerceReviewReply::query()->where('ecommerce_review_id', $review->id)->delete();
            DB::table('ecommerce_review_reports')->where('ecommerce_review_id', $review->id)->delete();
            $review->delete();
            $this->recount($review->ecommerce_product_id, $review->ecommerce_store_id);
        });
    }

    // ------------------------------------------------------------------ the seller's answer

    public function reply(int $storeId, int $reviewId, string $body): EcommerceReviewReply
    {
        $body = $this->clean($body, 1000);
        if ($body === null || mb_strlen($body) < 2) {
            throw new EcommerceOrderException('empty_reply', 'Write a reply.', 422);
        }

        $reply = DB::transaction(function () use ($storeId, $reviewId, $body) {
            $review = EcommerceReview::query()->whereKey($reviewId)->where('ecommerce_store_id', $storeId)->lockForUpdate()->first();
            if (! $review) {
                throw new EcommerceOrderException('not_found', 'Review not found.', 404);
            }
            if ($review->status === EcommerceReview::HIDDEN) {
                throw new EcommerceOrderException('review_hidden', 'This review is not visible.', 409);
            }
            $existing = EcommerceReviewReply::query()->where('ecommerce_review_id', $review->id)->first();
            if ($existing) {
                if ($existing->created_at->lt(now()->subDays(self::EDIT_DAYS))) {
                    throw new EcommerceOrderException('edit_closed', 'A reply can be changed for '.self::EDIT_DAYS.' days.', 409);
                }
                $existing->update(['body' => $body, 'edited_at' => now()]);

                return $existing->fresh();
            }

            return EcommerceReviewReply::query()->create(['ecommerce_review_id' => $review->id, 'ecommerce_store_id' => $storeId, 'body' => $body]);
        });

        if ($reply->wasRecentlyCreated) {
            $review = EcommerceReview::query()->find($reviewId);
            $this->push(User::query()->find($review->user_id), 'The seller replied', 'The seller replied to your review.', ['type' => 'review_reply', 'review_id' => (string) $review->id, 'push_type' => 'ecommerce_review']);
        }

        return $reply;
    }

    // ------------------------------------------------------------------ reports and moderation

    /** A customer or a seller (by their user id) reports a review; three different reporters hide it for an admin to look at. */
    public function report(int $userId, int $reviewId, ?string $reason): void
    {
        DB::transaction(function () use ($userId, $reviewId, $reason) {
            $review = EcommerceReview::query()->whereKey($reviewId)->lockForUpdate()->first();
            if (! $review || $review->user_id === $userId) {
                throw new EcommerceOrderException('not_found', 'Review not found.', 404);
            }
            $made = DB::table('ecommerce_review_reports')->insertOrIgnore(['ecommerce_review_id' => $reviewId, 'user_id' => $userId, 'reason' => $reason ? mb_substr($reason, 0, 255) : null, 'created_at' => now(), 'updated_at' => now()]);
            if (! $made) {
                return;
            }
            $count = (int) DB::table('ecommerce_review_reports')->where('ecommerce_review_id', $reviewId)->count();
            $review->report_count = $count;
            if ($count >= self::REPORTS_TO_HIDE && $review->status === EcommerceReview::PUBLISHED) {
                $review->status = EcommerceReview::FLAGGED;
            }
            $review->save();
            $this->recount($review->ecommerce_product_id, $review->ecommerce_store_id);
        });
    }

    /** Admin: hide a review with a reason. */
    public function hide(int $reviewId, int $adminId, string $reason): EcommerceReview
    {
        return $this->moderate($reviewId, EcommerceReview::HIDDEN, $adminId, $reason);
    }

    /** Admin: publish a flagged or hidden review again (reports are cleared so it does not flip straight back). */
    public function restore(int $reviewId, int $adminId): EcommerceReview
    {
        DB::table('ecommerce_review_reports')->where('ecommerce_review_id', $reviewId)->delete();

        return $this->moderate($reviewId, EcommerceReview::PUBLISHED, $adminId, null, true);
    }

    private function moderate(int $reviewId, string $status, int $adminId, ?string $reason, bool $clearReports = false): EcommerceReview
    {
        return DB::transaction(function () use ($reviewId, $status, $adminId, $reason, $clearReports) {
            $review = EcommerceReview::query()->whereKey($reviewId)->lockForUpdate()->first();
            if (! $review) {
                throw new EcommerceOrderException('not_found', 'Review not found.', 404);
            }
            $review->update(['status' => $status, 'hidden_reason' => $reason, 'hidden_by' => $status === EcommerceReview::HIDDEN ? $adminId : null] + ($clearReports ? ['report_count' => 0] : []));
            $this->recount($review->ecommerce_product_id, $review->ecommerce_store_id);

            return $review->fresh('reply');
        });
    }

    // ------------------------------------------------------------------ reading

    /** @return array{average: float, count: int, distribution: array<int, int>} published reviews of a product */
    public function summary(int $productId): array
    {
        $dist = DB::table('ecommerce_reviews')->where('ecommerce_product_id', $productId)->where('status', EcommerceReview::PUBLISHED)->selectRaw('rating, COUNT(*) as n')->groupBy('rating')->pluck('n', 'rating');
        $count = (int) $dist->sum();
        $sum = $dist->reduce(fn ($c, $n, $r) => $c + $r * $n, 0);

        return ['average' => $count ? round($sum / $count, 2) : 0.0, 'count' => $count, 'distribution' => [5 => (int) ($dist[5] ?? 0), 4 => (int) ($dist[4] ?? 0), 3 => (int) ($dist[3] ?? 0), 2 => (int) ($dist[2] ?? 0), 1 => (int) ($dist[1] ?? 0)]];
    }

    /** Recount the product's and the store's average and count from published reviews. */
    public function recount(int $productId, int $storeId): void
    {
        $p = DB::table('ecommerce_reviews')->where('ecommerce_product_id', $productId)->where('status', EcommerceReview::PUBLISHED)->selectRaw('COUNT(*) as n, AVG(rating) as a')->first();
        DB::table('ecommerce_products')->where('id', $productId)->update(['rating_avg' => round((float) $p->a, 2), 'rating_count' => (int) $p->n]);
        $s = DB::table('ecommerce_reviews')->where('ecommerce_store_id', $storeId)->where('status', EcommerceReview::PUBLISHED)->selectRaw('COUNT(*) as n, AVG(rating) as a')->first();
        DB::table('ecommerce_stores')->where('id', $storeId)->update(['rating' => round((float) $s->a, 2), 'rating_count' => (int) $s->n]);
    }

    // ------------------------------------------------------------------ questions

    public function ask(User $user, int $productId, string $question): EcommerceQuestion
    {
        $question = $this->clean($question, 500);
        if ($question === null || mb_strlen($question) < 5) {
            throw new EcommerceOrderException('question_short', 'Write your question (at least 5 characters).', 422);
        }
        $product = EcommerceProduct::query()->where('status', EcommerceProduct::STATUS_ACTIVE)->find($productId);
        if (! $product) {
            throw new EcommerceOrderException('not_found', 'Product not found.', 404);
        }
        if (EcommerceQuestion::query()->where('user_id', $user->id)->whereNull('answered_at')->count() >= 5) {
            throw new EcommerceOrderException('too_many_open', 'Wait for answers to your earlier questions first.', 409);
        }
        $q = EcommerceQuestion::query()->create(['ecommerce_product_id' => $productId, 'ecommerce_store_id' => $product->ecommerce_store_id, 'user_id' => $user->id, 'question' => $question, 'status' => $this->suspicious($question) ? 'hidden' : 'published']);
        $this->pushStore($product->ecommerce_store_id, 'New question', 'A customer asked a question about '.$product->name.'.', ['type' => 'question_new', 'question_id' => (string) $q->id]);

        return $q;
    }

    public function answer(int $storeId, int $questionId, string $answer): EcommerceQuestion
    {
        $answer = $this->clean($answer, 1000);
        if ($answer === null || mb_strlen($answer) < 2) {
            throw new EcommerceOrderException('empty_answer', 'Write an answer.', 422);
        }
        $q = DB::transaction(function () use ($storeId, $questionId, $answer) {
            $q = EcommerceQuestion::query()->whereKey($questionId)->where('ecommerce_store_id', $storeId)->lockForUpdate()->first();
            if (! $q) {
                throw new EcommerceOrderException('not_found', 'Question not found.', 404);
            }
            if ($q->answered_at) {
                throw new EcommerceOrderException('already_answered', 'This question was already answered.', 409);
            }
            $q->update(['answer' => $answer, 'answered_at' => now()]);

            return $q;
        });
        $this->push(User::query()->find($q->user_id), 'Your question was answered', 'The seller answered your question.', ['type' => 'question_answered', 'product_id' => (string) $q->ecommerce_product_id, 'push_type' => 'ecommerce_review']);

        return $q;
    }

    public function hideQuestion(int $questionId, bool $hide): EcommerceQuestion
    {
        $q = EcommerceQuestion::query()->findOrFail($questionId);
        $q->update(['status' => $hide ? 'hidden' : 'published']);

        return $q;
    }

    // ------------------------------------------------------------------ helpers

    private function mine(User $user, int $reviewId): EcommerceReview
    {
        $review = EcommerceReview::query()->whereKey($reviewId)->where('user_id', $user->id)->lockForUpdate()->first();
        if (! $review) {
            throw new EcommerceOrderException('not_found', 'Review not found.', 404);
        }

        return $review;
    }

    private function checkRating(int $rating): void
    {
        if ($rating < 1 || $rating > 5) {
            throw new EcommerceOrderException('invalid_rating', 'Choose 1 to 5 stars.', 422);
        }
    }

    private function clean(?string $text, int $max): ?string
    {
        $text = trim(strip_tags((string) $text));

        return $text === '' ? null : mb_substr($text, 0, $max);
    }

    /** A phone number, a link or a banned word: held for an admin instead of published. */
    private function suspicious(string $text): bool
    {
        if (preg_match('/(\+?\d[\d\s\-]{8,}\d)|https?:\/\/|www\.|@[a-z0-9_]{3,}\.[a-z]{2,}/i', $text)) {
            return true;
        }
        $words = array_filter(array_map('trim', explode(',', strtolower((string) get_settings('ecommerce_review_banned_words')))));
        $lower = strtolower($text);
        foreach ($words as $w) {
            if ($w !== '' && str_contains($lower, $w)) {
                return true;
            }
        }

        return false;
    }

    private function pushStore(int $storeId, string $title, string $body, array $data): void
    {
        $owner = EcommerceStore::query()->with('user')->find($storeId)?->user;
        $this->push($owner, $title, $body, $data + ['store_id' => (string) $storeId, 'vertical' => 'ecommerce']);
    }

    private function push(?User $user, string $title, string $body, array $data): void
    {
        if (! $user || empty($user->fcm_token)) {
            return;
        }
        try {
            dispatch(new SendPushNotification($user, $title, $body, $data + ['vertical' => 'ecommerce']));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Ecommerce review push failed', ['message' => $e->getMessage()]);
        }
    }
}
