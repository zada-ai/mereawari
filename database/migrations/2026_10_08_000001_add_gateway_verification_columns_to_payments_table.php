<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Gateway proof stored with every payment that is settled:
     *  - gateway_order_id: id the provider created for this payment at checkout (session / order / reference)
     *  - gateway_reference: provider's own payment id, confirmed server-side; unique so one provider
     *    payment can never settle two payment rows.
     */
    public function up()
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->string('gateway', 40)->nullable()->after('status');
            $table->string('gateway_order_id', 191)->nullable()->after('gateway');
            $table->string('gateway_reference', 191)->nullable()->after('gateway_order_id');
            $table->decimal('amount_paid', 12, 2)->nullable()->after('gateway_reference');
            $table->string('currency_paid', 10)->nullable()->after('amount_paid');
            $table->timestamp('verified_at')->nullable()->after('currency_paid');

            $table->unique(['gateway', 'gateway_reference'], 'payments_gateway_reference_unique');
        });
    }

    public function down()
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique('payments_gateway_reference_unique');
            $table->dropColumn(['gateway', 'gateway_order_id', 'gateway_reference', 'amount_paid', 'currency_paid', 'verified_at']);
        });
    }
};
