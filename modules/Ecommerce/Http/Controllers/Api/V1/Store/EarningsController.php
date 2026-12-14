<?php

namespace Modules\Ecommerce\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Modules\Ecommerce\Http\Controllers\Api\Concerns\AuthorizesStorePortal;
use Modules\Ecommerce\Http\Controllers\Api\Concerns\FormatsEcommerceApiResponse;
use Modules\Ecommerce\Models\EcommerceSellerLedgerEntry;
use Modules\Ecommerce\Models\EcommerceSellerPayout;
use Modules\Ecommerce\Services\EcommercePayoutService;
use Modules\Ecommerce\Services\EcommerceSellerLedgerService;
use Modules\Ecommerce\Services\EcommerceStorePayoutMethodService;
use Modules\Ecommerce\Services\StorePortalContext;

/**
 * @group Ecommerce-Store-Api-Earnings
 *
 * What the platform owes the seller: the balance split into payable, still in the hold, held back by an open return or
 * a withhold, and already paid; the ledger lines behind it; and the payout batches.
 */
class EarningsController extends Controller
{
    use AuthorizesStorePortal;
    use FormatsEcommerceApiResponse;

    public function __construct(
        private readonly EcommerceSellerLedgerService $ledger,
        private readonly EcommerceStorePayoutMethodService $methods,
        private readonly StorePortalContext $portal,
    ) {
    }

    public function summary(): JsonResponse
    {
        $store = $this->store();
        $entries = EcommerceSellerLedgerEntry::query()->where('ecommerce_store_id', $store->id)->orderByDesc('id')->limit(30)->get();
        $paidIds = EcommerceSellerPayout::query()->where('status', EcommerceSellerPayout::PAID)->whereIn('id', $entries->pluck('payout_id')->filter())->pluck('id')->all();

        return $this->success([
            'summary' => $this->ledger->summary($store->id),
            'minimum_payout' => EcommercePayoutService::minimumAmount(),
            'hold_days' => EcommerceSellerLedgerService::holdDays(),
            'has_payout_account' => $this->methods->storeHasValidPayoutAccount($store),
            'withheld' => $store->payout_withheld_at !== null,
            'entries' => $entries->map(fn ($e) => [
                'id' => $e->id,
                'type' => $e->type,
                'amount' => $e->amount,
                'note' => $e->note,
                'sub_order_id' => $e->ecommerce_sub_order_id,
                'available_at' => $e->available_at?->toIso8601String(),
                'status' => $e->payout_id ? (in_array($e->payout_id, $paidIds, true) ? 'paid' : 'in_payout') : ($e->amount < 0 || ! $e->available_at || $e->available_at->isPast() ? 'payable' : 'pending'),
                'created_at' => $e->created_at?->toIso8601String(),
            ])->all(),
        ]);
    }

    /**
     * The seller's own statement as CSV: every ledger line in the range with the same status the app shows.
     *
     * @queryParam from date Start day (default 90 days ago). Example: 2026-10-01
     * @queryParam to date End day (default today). Example: 2026-10-31
     */
    public function export(Request $request): StreamedResponse
    {
        $store = $this->store();
        $v = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);
        $from = Carbon::parse($v['from'] ?? now()->subDays(90))->startOfDay();
        $to = Carbon::parse($v['to'] ?? now())->endOfDay();
        abort_if($from->diffInDays($to) > 366, 422, 'Pick a range of a year or less.');

        $query = EcommerceSellerLedgerEntry::query()->where('ecommerce_store_id', $store->id)->whereBetween('created_at', [$from, $to])->orderBy('id');
        $paidPayouts = EcommerceSellerPayout::query()->where('ecommerce_store_id', $store->id)->where('status', EcommerceSellerPayout::PAID)->pluck('id')->all();

        return response()->streamDownload(function () use ($query, $paidPayouts) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['date', 'type', 'note', 'amount', 'status', 'available_from'], ',', '"', '');
            foreach ($query->lazyById(1000) as $e) {
                $status = $e->payout_id ? (in_array($e->payout_id, $paidPayouts, true) ? 'paid' : 'in_payout') : ($e->amount < 0 || ! $e->available_at || $e->available_at->isPast() ? 'payable' : 'pending');
                $note = (string) $e->note;
                // A spreadsheet runs text that starts with = + - @ as a formula.
                $note = $note !== '' && in_array($note[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$note : $note;
                fputcsv($out, [$e->created_at?->toDateString(), $e->type, $note, $e->amount, $status, $e->available_at?->toDateString()], ',', '"', '');
            }
            fclose($out);
        }, 'statement-'.$from->toDateString().'-to-'.$to->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function payouts(): JsonResponse
    {
        $store = $this->store();
        $page = EcommerceSellerPayout::query()->where('ecommerce_store_id', $store->id)->orderByDesc('id')->paginate(20);

        return $this->success($page->getCollection()->map(fn ($p) => [
            'id' => $p->id,
            'payout_no' => $p->payout_no,
            'amount' => $p->amount,
            'entry_count' => $p->entry_count,
            'status' => $p->status,
            'reference_no' => $p->status === EcommerceSellerPayout::PAID ? $p->reference_no : null,
            'paid_at' => $p->paid_at?->toIso8601String(),
            'created_at' => $p->created_at?->toIso8601String(),
        ])->all(), $this->paginationMeta($page));
    }

    private function store()
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreOrders($portal);
        // Money figures are for owners and managers; order staff only handle orders.
        $this->authorizeStoreReports($portal);

        return $this->portal->resolveCurrentStore();
    }
}
