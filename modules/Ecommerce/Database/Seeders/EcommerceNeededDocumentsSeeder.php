<?php

namespace Modules\Ecommerce\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Ecommerce\Models\EcommerceStoreNeededDocument;
use Modules\Ecommerce\Models\EcommerceStoreOwnerNeededDocument;

class EcommerceNeededDocumentsSeeder extends Seeder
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
        ];

        foreach ($ownerDocs as $doc) {
            EcommerceStoreOwnerNeededDocument::firstOrCreate(['name' => $doc['name']], $doc);
        }

        $storeDocs = [
            [
                'name' => 'Bank Account Proof',
                'doc_type' => 'image',
                'document_name_front' => 'Cancelled cheque or bank statement',
                'has_identify_number' => true,
                'has_expiry_date' => false,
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
            EcommerceStoreNeededDocument::firstOrCreate(['name' => $doc['name']], $doc);
        }
    }
}
