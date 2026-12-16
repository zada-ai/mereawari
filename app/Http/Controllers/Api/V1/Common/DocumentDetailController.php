<?php

namespace App\Http\Controllers\Api\V1\Common;

use App\Http\Controllers\Api\V1\BaseController;
use App\Http\Controllers\Controller;
use App\Models\Admin\Driver;
use Illuminate\Http\Request;
use App\Http\Requests\ExtractDocumentRequest;
use App\Services\DocumentFieldExtractorService;
use App\Services\OcrSpaceService;
use Illuminate\Support\Facades\Storage;

class DocumentDetailController extends BaseController
{
    public function fetchDocumentDetail(
        ExtractDocumentRequest $request,
        OcrSpaceService $ocr,
        DocumentFieldExtractorService $extractor
    ) {
        // $driver = Driver::find(1);
        // $driverDocuments = $driver->driverDocument()->where('document_id',1)->first();

        // $imagePath = parse_url($driverDocuments->image, PHP_URL_PATH);
        // $absolutePath = Storage::disk('public')->path($imagePath);
        $typeHint = $request->document_type ?? null;

        $path = $request->file('document')->store('api_documents', 'public');
        $absolutePath = Storage::disk('public')->path($path);

        try {
            $ocrText = $ocr->extractText($absolutePath);
        } finally {
            Storage::disk('public')->delete($path);
        }

        if (empty($ocrText)) {
            return response()->json([
                'success' => false,
                'message' => 'Could not extract any text from the uploaded file.',
            ], 422);
        }

        $fields = $extractor->extract($ocrText, $typeHint);
        // $fields = array_filter($fields, fn ($v) => $v !== null);

        return response()->json([
            'success' => true,
            'data'    => $fields,
        ]);
    }
}
