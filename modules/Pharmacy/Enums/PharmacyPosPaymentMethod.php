<?php

namespace Modules\Pharmacy\Enums;

/**
 * @group Pharmacy-Enum-Pos-Payment-Method
 *
 * Counter tender type for a store-portal POS order (cash, card, or UPI collected
 * in person). Deliberately separate from PharmacyPaymentMethod, which governs the
 * customer app's own checkout (cash/wallet/online-gateway) — POS tenders are
 * always collected immediately at the counter, never through the app gateway.
 */
enum PharmacyPosPaymentMethod: string
{
    case Cash = 'cash';
    case Card = 'card';
    case Upi = 'upi';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** Human-readable label for UI. */
    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Cash',
            self::Card => 'Card',
            self::Upi => 'UPI',
        };
    }

    /**
     * The PharmacyOrder.payment_method value this tender maps to for settlement
     * purposes — only Cash is distinguished (it posts to the COD ledger at
     * settlement); Card/UPI are treated as already-settled non-cash tenders.
     */
    public function orderPaymentMethod(): PharmacyPaymentMethod
    {
        return $this === self::Cash ? PharmacyPaymentMethod::Cash : PharmacyPaymentMethod::Online;
    }
}
