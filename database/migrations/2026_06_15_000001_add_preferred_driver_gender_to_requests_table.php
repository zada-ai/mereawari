<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddPreferredDriverGenderToRequestsTable extends Migration
{
    public function up()
    {
        if (Schema::hasTable('requests') && !Schema::hasColumn('requests', 'preferred_driver_gender')) {
            Schema::table('requests', function (Blueprint $table) {
                $table->string('preferred_driver_gender')->nullable()->after('book_for_other_contact_name');
            });
        }
    }

    public function down()
    {
        if (Schema::hasColumn('requests', 'preferred_driver_gender')) {
            Schema::table('requests', function (Blueprint $table) {
                $table->dropColumn('preferred_driver_gender');
            });
        }
    }
}
