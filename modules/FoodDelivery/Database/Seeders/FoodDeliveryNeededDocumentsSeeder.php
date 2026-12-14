<?php

namespace Modules\FoodDelivery\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\FoodDelivery\Models\StoreNeededDocument;
use Modules\FoodDelivery\Models\StoreOwnerNeededDocument;

class FoodDeliveryNeededDocumentsSeeder extends Seeder
{
    public function run(): void
    {
        $ownerDocs = [
            [
                'name' => 'ID Proof',
                'doc_type' => 'image',
                'image_type' => 'front_and_back',
                'document_name_front' => 'ID Front',
                'document_name_back' => 'ID Back',
                'has_identify_number' => true,
                'identify_number_locale_key' => 'identification number',
                'has_expiry_date' => true,
                'is_editable' => true,
                'is_required' => true,
                'active' => true,
            ],
            [
                'name' => 'Business Registration',
                'doc_type' => 'image',
                'image_type' => 'front',
                'document_name_front' => 'Business Registration',
                'has_identify_number' => false,
                'has_expiry_date' => true,
                'is_editable' => true,
                'is_required' => true,
                'active' => true,
            ],
        ];

        foreach ($ownerDocs as $doc) {
            StoreOwnerNeededDocument::firstOrCreate(['name' => $doc['name']], $doc);
        }

        $storeDocs = [
            [
                'name' => 'FSSAI / Food License',
                'doc_type' => 'image',
                'image_type' => 'front',
                'document_name_front' => 'FSSAI License',
                'has_identify_number' => true,
                'identify_number_locale_key' => 'license number',
                'has_expiry_date' => true,
                'is_editable' => true,
                'is_required' => true,
                'active' => true,
            ],
            [
                'name' => 'Shop & Establishment',
                'doc_type' => 'image',
                'image_type' => 'front',
                'document_name_front' => 'Shop & Establishment',
                'has_identify_number' => false,
                'has_expiry_date' => true,
                'is_editable' => true,
                'is_required' => true,
                'active' => true,
            ],
            [
                'name' => 'GST Certificate',
                'doc_type' => 'image',
                'image_type' => 'front',
                'document_name_front' => 'GST Certificate',
                'has_identify_number' => true,
                'identify_number_locale_key' => 'GST number',
                'has_expiry_date' => false,
                'is_editable' => true,
                'is_required' => false,
                'active' => true,
            ],
        ];

        foreach ($storeDocs as $doc) {
            StoreNeededDocument::firstOrCreate(['name' => $doc['name']], $doc);
        }
    }
}
