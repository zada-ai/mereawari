<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddRequestTransactionIdToWalletHistories extends Migration
{
    public function up()
    {
        foreach (['driver_wallet_history', 'user_wallet_history', 'owner_wallet_histories'] as $table) {
            if (Schema::hasTable($table) && !Schema::hasColumn($table, 'request_transaction_id')) {
                Schema::table($table, function (Blueprint $blueprint) {
                    $blueprint->unsignedBigInteger('request_transaction_id')->nullable()->after('transaction_id');
                });
            }
        }
    }

    public function down()
    {
        foreach (['driver_wallet_history', 'user_wallet_history', 'owner_wallet_histories'] as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'request_transaction_id')) {
                Schema::table($table, function (Blueprint $blueprint) {
                    $blueprint->dropColumn('request_transaction_id');
                });
            }
        }
    }
}
