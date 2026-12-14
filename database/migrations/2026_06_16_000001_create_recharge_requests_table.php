<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateRechargeRequestsTable extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('recharge_requests')) {
            Schema::create('recharge_requests', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('payment_receipt');
                $table->decimal('amount', 12, 2);
                $table->string('type'); // user, driver, owners
                $table->unsignedBigInteger('requested_by')->index();
                $table->text('additional_comment')->nullable();
                $table->string('status')->default('pending'); // pending, approved, rejected
                $table->text('reason_for_approve_disapprove')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('recharge_requests');
    }
}
