<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bulk_import_batches') || Schema::hasColumn('bulk_import_batches', 'zip_path')) {
            return;
        }

        Schema::table('bulk_import_batches', function (Blueprint $table) {
            // The optional ZIP of pictures uploaded with the file; deleted once the import is done.
            $table->string('zip_path')->nullable()->after('file_path');
            $table->string('zip_name')->nullable()->after('zip_path');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('bulk_import_batches', 'zip_path')) {
            Schema::table('bulk_import_batches', function (Blueprint $table) {
                $table->dropColumn(['zip_path', 'zip_name']);
            });
        }
    }
};
