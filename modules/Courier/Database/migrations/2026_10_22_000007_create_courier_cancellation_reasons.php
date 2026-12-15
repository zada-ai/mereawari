<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Reasons a person can pick when cancelling, managed by the admin and translated. `actor` is who may pick
        // it (customer today; driver reasons use the same table later).
        Schema::create('courier_cancellation_reasons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40);
            $table->string('actor', 12)->default('customer');
            $table->boolean('requires_note')->default(false);
            $table->boolean('active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['actor', 'code'], 'courier_cancel_reason_unique');
        });

        Schema::create('courier_cancellation_reason_translations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('reason_id');
            $table->string('locale', 20);
            $table->string('label', 120);

            $table->foreign('reason_id', 'courier_cancel_reason_trans_fk')->references('id')->on('courier_cancellation_reasons')->cascadeOnDelete();
            $table->unique(['reason_id', 'locale'], 'courier_cancel_reason_trans_unique');
        });

        // What the customer wrote when the reason asks for a note.
        Schema::table('courier_orders', function (Blueprint $table) {
            $table->string('cancellation_note', 255)->nullable()->after('cancellation_reason_code');
        });

        $defaults = [
            ['changed_mind', false, [
                'en' => 'I changed my mind', 'es' => 'Cambié de opinión', 'ar' => 'غيّرت رأيي', 'fr' => 'J’ai changé d’avis',
            ]],
            ['booked_by_mistake', false, [
                'en' => 'I booked by mistake', 'es' => 'Reservé por error', 'ar' => 'حجزت بالخطأ', 'fr' => 'J’ai réservé par erreur',
            ]],
            ['wrong_details', false, [
                'en' => 'I entered the wrong details', 'es' => 'Introduje datos incorrectos', 'ar' => 'أدخلت بيانات خاطئة', 'fr' => 'J’ai saisi de mauvaises informations',
            ]],
            ['found_other_option', false, [
                'en' => 'I found another way to send it', 'es' => 'Encontré otra forma de enviarlo', 'ar' => 'وجدت طريقة أخرى للإرسال', 'fr' => 'J’ai trouvé un autre moyen de l’envoyer',
            ]],
            ['taking_too_long', false, [
                'en' => 'It is taking too long', 'es' => 'Está tardando demasiado', 'ar' => 'الأمر يستغرق وقتًا طويلًا', 'fr' => 'Cela prend trop de temps',
            ]],
            ['other', true, [
                'en' => 'Something else', 'es' => 'Otro motivo', 'ar' => 'سبب آخر', 'fr' => 'Autre raison',
            ]],
        ];

        foreach ($defaults as $i => [$code, $note, $labels]) {
            $id = DB::table('courier_cancellation_reasons')->insertGetId([
                'code' => $code, 'actor' => 'customer', 'requires_note' => $note, 'active' => true, 'sort_order' => $i + 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($labels as $locale => $label) {
                DB::table('courier_cancellation_reason_translations')->insert(['reason_id' => $id, 'locale' => $locale, 'label' => $label]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('courier_orders', function (Blueprint $table) {
            $table->dropColumn('cancellation_note');
        });
        Schema::dropIfExists('courier_cancellation_reason_translations');
        Schema::dropIfExists('courier_cancellation_reasons');
    }
};
