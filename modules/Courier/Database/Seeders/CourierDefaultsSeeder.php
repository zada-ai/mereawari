<?php

namespace Modules\Courier\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Courier\Models\CourierParcelCategory;
use Modules\Courier\Models\CourierPricingRule;
use Modules\Courier\Models\CourierSizeTier;

/**
 * Starter size tiers and a global pricing rule so quotes work immediately after install.
 * Only seeds into empty tables; admins own the numbers afterwards.
 */
class CourierDefaultsSeeder extends Seeder
{
    public function run(): void
    {
        if (CourierSizeTier::query()->doesntExist()) {
            foreach ([
                ['code' => 'S', 'name' => 'Small (up to 2 kg)', 'max_weight_kg' => 2, 'max_length_cm' => 30, 'max_width_cm' => 25, 'max_height_cm' => 15, 'fare_amount' => 0, 'sort_order' => 1],
                ['code' => 'M', 'name' => 'Medium (up to 10 kg)', 'max_weight_kg' => 10, 'max_length_cm' => 50, 'max_width_cm' => 40, 'max_height_cm' => 30, 'fare_amount' => 20, 'sort_order' => 2],
                ['code' => 'L', 'name' => 'Large (up to 25 kg)', 'max_weight_kg' => 25, 'max_length_cm' => 80, 'max_width_cm' => 60, 'max_height_cm' => 50, 'fare_amount' => 60, 'sort_order' => 3],
            ] as $tier) {
                CourierSizeTier::query()->create($tier + ['active' => true]);
            }
        }

        if (CourierParcelCategory::query()->doesntExist()) {
            $this->seedCategories();
        }

        if (CourierPricingRule::query()->doesntExist()) {
            CourierPricingRule::query()->create([
                'zone_id' => null,
                'vehicle_type_id' => null,
                'service_level' => 'standard',
                'base_fare' => 40,
                'base_distance_km' => 2,
                'per_km_fare' => 10,
                'per_extra_stop_fare' => 15,
                'min_fare' => 40,
                'express_multiplier' => 1.5,
                'platform_commission_percent' => 20,
                'cod_fee_percent' => 0,
                'active' => true,
            ]);
        }
    }

    /** The categories the 6amMart-style "What are you sending?" screen starts with (admins edit them afterwards). */
    private function seedCategories(): void
    {
        $rows = [
            ['gifts', 0, true, [
                'en' => ['Gifts', 'Send heartfelt presents, right on time'],
                'es' => ['Regalos', 'Envía presentes con cariño, justo a tiempo'],
                'ar' => ['هدايا', 'أرسل هداياك في الوقت المناسب'],
                'fr' => ['Cadeaux', 'Envoyez vos présents, à l\'heure'],
            ]],
            ['documents', 0, false, [
                'en' => ['Documents', 'From IDs to forms, we deliver it all'],
                'es' => ['Documentos', 'Desde identificaciones hasta formularios, lo entregamos todo'],
                'ar' => ['مستندات', 'من الهويات إلى النماذج، نوصل كل شيء'],
                'fr' => ['Documents', 'Des pièces d\'identité aux formulaires, nous livrons tout'],
            ]],
            ['electronics', 10, true, [
                'en' => ['Electronics', 'Safeguard your gadgets with secure delivery'],
                'es' => ['Electrónica', 'Protege tus dispositivos con una entrega segura'],
                'ar' => ['إلكترونيات', 'احمِ أجهزتك بتوصيل آمن'],
                'fr' => ['Électronique', 'Protégez vos appareils grâce à une livraison sécurisée'],
            ]],
            ['package', 0, false, [
                'en' => ['Package', 'Small or large packages delivered fast'],
                'es' => ['Paquete', 'Paquetes pequeños o grandes entregados rápido'],
                'ar' => ['طرد', 'طرود صغيرة أو كبيرة تصل بسرعة'],
                'fr' => ['Colis', 'Petits ou grands colis livrés rapidement'],
            ]],
            ['medicines', 0, true, [
                'en' => ['Medicines', 'Get medical essentials, delivered swiftly'],
                'es' => ['Medicinas', 'Recibe lo esencial de salud, entregado con rapidez'],
                'ar' => ['أدوية', 'احصل على احتياجاتك الطبية بسرعة'],
                'fr' => ['Médicaments', 'Recevez vos produits de santé rapidement'],
            ]],
            ['pet-supplies', 0, false, [
                'en' => ['Pet Supplies', 'Everything your furry friend needs'],
                'es' => ['Artículos para mascotas', 'Todo lo que tu mascota necesita'],
                'ar' => ['مستلزمات الحيوانات الأليفة', 'كل ما يحتاجه صديقك الصغير'],
                'fr' => ['Animalerie', 'Tout ce dont votre compagnon a besoin'],
            ]],
        ];

        foreach ($rows as $i => [$code, $surcharge, $fragile, $names]) {
            $category = CourierParcelCategory::query()->create([
                'code' => $code, 'surcharge' => $surcharge, 'default_fragile' => $fragile,
                'blocked' => false, 'sort_order' => $i + 1, 'active' => true,
            ]);
            foreach ($names as $locale => [$name, $description]) {
                $category->translations()->create(['locale' => $locale, 'name' => $name, 'description' => $description]);
            }
        }
    }
}
