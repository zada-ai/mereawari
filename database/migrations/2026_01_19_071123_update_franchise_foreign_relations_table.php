<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {

        if (Schema::hasTable('requests')) {
            if (!Schema::hasColumn('requests', 'franchise_owner_id')) {
                Schema::table('requests', function (Blueprint $table) {

                    $foreignKeyExists = DB::select(
                        "SELECT CONSTRAINT_NAME 
                        FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE 
                        WHERE TABLE_NAME = 'franchises' 
                        AND COLUMN_NAME = 'franchise_owner_id' 
                        AND CONSTRAINT_SCHEMA = DATABASE()"
                    );
                    if(!$foreignKeyExists){
                        $table->foreign('franchise_owner_id')
                                ->references('id')
                                ->on('franchises')
                                ->onDelete('cascade');
                    }
                    
                });
            }
        } 
        if (Schema::hasTable('drivers')) {
            if (!Schema::hasColumn('drivers', 'franchise_owner_id')) {
                Schema::table('drivers', function (Blueprint $table) {

                    $foreignKeyExists = DB::select(
                        "SELECT CONSTRAINT_NAME 
                        FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE 
                        WHERE TABLE_NAME = 'franchises' 
                        AND COLUMN_NAME = 'franchise_owner_id' 
                        AND CONSTRAINT_SCHEMA = DATABASE()"
                    );
                    if(!$foreignKeyExists){
                        $table->foreign('franchise_owner_id')
                                ->references('id')
                                ->on('franchises')
                                ->onDelete('cascade');
                    }
                    
                });
            }
        } 
         if (Schema::hasTable('wallet_withdrawal_requests')) {
            if (!Schema::hasColumn('wallet_withdrawal_requests', 'franchise_id')) {
                Schema::table('wallet_withdrawal_requests', function (Blueprint $table) {

                    $foreignKeyExists = DB::select(
                        "SELECT CONSTRAINT_NAME 
                        FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE 
                        WHERE TABLE_NAME = 'franchises' 
                        AND COLUMN_NAME = 'franchise_id' 
                        AND CONSTRAINT_SCHEMA = DATABASE()"
                    );
                    if(!$foreignKeyExists){
                        $table->foreign('franchise_id')
                                ->references('id')
                                ->on('franchises')
                                ->onDelete('cascade');
                    }
                    
                });
            }
        }
        if (Schema::hasTable('requests')) {
            if (!Schema::hasColumn('requests', 'franchise_promo_id')) {
                Schema::table('requests', function (Blueprint $table) {

                    $foreignKeyExists = DB::select(
                        "SELECT CONSTRAINT_NAME 
                        FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE 
                        WHERE TABLE_NAME = 'franchise_promo_code' 
                        AND COLUMN_NAME = 'franchise_promo_id' 
                        AND CONSTRAINT_SCHEMA = DATABASE()"
                    );
                    if(!$foreignKeyExists){
                        $table->foreign('franchise_promo_id')
                                ->references('id')
                                ->on('franchise_promo_code')
                                ->onDelete('cascade');
                    }
                    
                });
            }
        }
        if (Schema::hasTable('promo_users')) {
            if (!Schema::hasColumn('promo_users', 'franchise_promo_id')) {
                Schema::table('promo_users', function (Blueprint $table) {

                    $foreignKeyExists = DB::select(
                        "SELECT CONSTRAINT_NAME 
                        FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE 
                        WHERE TABLE_NAME = 'franchise_promo_code' 
                        AND COLUMN_NAME = 'franchise_promo_id' 
                        AND CONSTRAINT_SCHEMA = DATABASE()"
                    );
                    if(!$foreignKeyExists){
                        $table->foreign('franchise_promo_id')
                                ->references('id')
                                ->on('franchise_promo_code')
                                ->onDelete('cascade');
                    }
                    
                });
            }
        }
        //
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        //
    }
};