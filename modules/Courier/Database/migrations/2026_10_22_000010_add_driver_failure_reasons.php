<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The cancellation-reasons table also holds the reasons a driver gives when a stop cannot be completed
        // (actor = driver). `applies_to` says which stops offer a reason; `is_system` marks the ones the money rules
        // and the return leg depend on (call-out fee, return trip), which can be reworded but never removed.
        Schema::table('courier_cancellation_reasons', function (Blueprint $table) {
            $table->string('applies_to', 8)->default('both')->after('actor'); // both | pickup | dropoff
            $table->boolean('is_system')->default(false)->after('applies_to');
        });

        $defaults = [
            ['sender_unavailable', 'pickup', [
                'en' => 'Sender unavailable', 'es' => 'Remitente no disponible', 'ar' => 'المرسل غير متاح', 'fr' => 'Expéditeur indisponible',
            ]],
            ['recipient_unavailable', 'dropoff', [
                'en' => 'Recipient unavailable', 'es' => 'Destinatario no disponible', 'ar' => 'المستلم غير متاح', 'fr' => 'Destinataire indisponible',
            ]],
            ['wrong_address', 'both', [
                'en' => 'Wrong address', 'es' => 'Dirección incorrecta', 'ar' => 'عنوان خاطئ', 'fr' => 'Mauvaise adresse',
            ]],
            ['recipient_refused', 'dropoff', [
                'en' => 'Recipient refused', 'es' => 'El destinatario rechazó', 'ar' => 'رفض المستلم', 'fr' => 'Destinataire a refusé',
            ]],
            ['other', 'both', [
                'en' => 'Other', 'es' => 'Otro', 'ar' => 'أخرى', 'fr' => 'Autre',
            ]],
        ];

        foreach ($defaults as $i => [$code, $appliesTo, $labels]) {
            $id = DB::table('courier_cancellation_reasons')->insertGetId([
                'code' => $code, 'actor' => 'driver', 'applies_to' => $appliesTo, 'is_system' => true, 'requires_note' => false,
                'active' => true, 'sort_order' => $i + 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($labels as $locale => $label) {
                DB::table('courier_cancellation_reason_translations')->insert(['reason_id' => $id, 'locale' => $locale, 'label' => $label]);
            }
        }
    }

    public function down(): void
    {
        $ids = DB::table('courier_cancellation_reasons')->where('actor', 'driver')->pluck('id');
        DB::table('courier_cancellation_reason_translations')->whereIn('reason_id', $ids)->delete();
        DB::table('courier_cancellation_reasons')->where('actor', 'driver')->delete();

        Schema::table('courier_cancellation_reasons', function (Blueprint $table) {
            $table->dropColumn(['applies_to', 'is_system']);
        });
    }
};
