<?php

namespace Modules\Pharmacy\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Pharmacy\Models\PharmacyStoreNeededDocument;
use Modules\Pharmacy\Models\PharmacyStoreOwnerNeededDocument;

class PharmacyNeededDocumentsSeeder extends Seeder
{
    public function run(): void
    {
        $ownerDocs = [
            [
                'name' => 'ID Proof',
                'doc_type' => 'image',
                'document_name_front' => 'ID Front',
                'document_name_back' => 'ID Back',
                'has_identify_number' => true,
                'has_expiry_date' => true,
                'is_editable' => true,
                'is_required' => true,
                'active' => true,
            ],
            [
                'name' => 'Business Registration',
                'doc_type' => 'image',
                'document_name_front' => 'Business Registration',
                'has_identify_number' => false,
                'has_expiry_date' => true,
                'is_editable' => true,
                'is_required' => true,
                'active' => true,
            ],
            [
                // Pharmacy's regulatory requirement is purely this seeded needed-document row —
                // no schema change, per the architecture plan (§3). License number is captured
                // via the existing identify_number field, renewal date via expiry_date.
                'name' => 'Pharmacy License',
                'doc_type' => 'image',
                'document_name_front' => 'Pharmacy License',
                'has_identify_number' => true,
                'has_expiry_date' => true,
                'is_editable' => true,
                'is_required' => true,
                'active' => true,
            ],
        ];

        foreach ($ownerDocs as $doc) {
            PharmacyStoreOwnerNeededDocument::firstOrCreate(['name' => $doc['name']], $doc);
        }

        $storeDocs = [
            [
                'name' => 'Drug License (Retail)',
                'doc_type' => 'image',
                'document_name_front' => 'Drug License',
                'has_identify_number' => true,
                'has_expiry_date' => true,
                'is_editable' => true,
                'is_required' => true,
                'active' => true,
            ],
            [
                'name' => 'Shop & Establishment',
                'doc_type' => 'image',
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
                'document_name_front' => 'GST Certificate',
                'has_identify_number' => true,
                'has_expiry_date' => false,
                'is_editable' => true,
                'is_required' => false,
                'active' => true,
            ],
        ];

        foreach ($storeDocs as $doc) {
            PharmacyStoreNeededDocument::firstOrCreate(['name' => $doc['name']], $doc);
        }
    }
}
