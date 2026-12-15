<?php

namespace Modules\FoodDelivery\Http\Controllers\Api\V1\Store;

use App\Base\Constants\Masters\DriverDocumentStatus;
use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\FoodDelivery\Http\Controllers\Api\Concerns\AuthorizesStorePortal;
use Modules\FoodDelivery\Http\Controllers\Api\Concerns\FormatsFoodApiResponse;
use Modules\FoodDelivery\Models\StoreDocument;
use Modules\FoodDelivery\Models\StoreNeededDocument;
use Modules\FoodDelivery\Models\StoreOwnerDocument;
use Modules\FoodDelivery\Models\StoreOwnerNeededDocument;
use Modules\FoodDelivery\Services\StorePortalContext;

/**
 * @group Food-Store-Api-Documents
 *
 * Store mobile list and upload for owner and branch KYC documents.
 */
class DocumentController extends Controller
{
    use AuthorizesStorePortal;
    use FormatsFoodApiResponse;

    /**
     * DocumentController constructor.
     *
     * @param StorePortalContext $portal
     */
    public function __construct(private readonly StorePortalContext $portal)
    {
    }

    /**
     * List required/uploaded owner KYC documents.
     */
    public function ownerIndex(): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeOwnerDocuments($portal);

        $owner = $this->portal->owner()->load('user');

        return $this->success([
            'entity_id' => $owner->id,
            'documents' => $this->buildDocumentList(
                StoreOwnerNeededDocument::query(),
                StoreOwnerDocument::query()->where('user_id', $owner->user_id)->get()->keyBy('document_id')
            ),
        ]);
    }

    /**
     * Upload or replace an owner KYC document.
     *
     * @urlParam documentId integer required Needed-document type id.
     */
    public function ownerUpload(Request $request, int $documentId): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeOwnerDocuments($portal);
        $this->denyIfDemo();

        $owner = $this->portal->owner();

        return $this->uploadDocument(
            $request,
            $documentId,
            StoreOwnerNeededDocument::query(),
            StoreOwnerDocument::class,
            'user_id',
            (int) $owner->user_id,
            'uploads/food/documents/store-owners/'.$owner->user_id,
            $owner
        );
    }

    /**
     * List required/uploaded branch KYC documents for the active store.
     */
    public function branchIndex(): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeBranchDocuments($portal);

        $store = $this->portal->resolveCurrentStore();

        return $this->success([
            'entity_id' => $store->id,
            'documents' => $this->buildDocumentList(
                StoreNeededDocument::query(),
                StoreDocument::query()->where('food_store_id', $store->id)->get()->keyBy('document_id')
            ),
        ]);
    }

    /**
     * Upload or replace a branch KYC document for the active store.
     *
     * @urlParam documentId integer required Needed-document type id.
     */
    public function branchUpload(Request $request, int $documentId): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeBranchDocuments($portal);
        $this->denyIfDemo();

        $store = $this->portal->ownedStore($this->portal->resolveCurrentStore()->id);

        return $this->uploadDocument(
            $request,
            $documentId,
            StoreNeededDocument::query(),
            StoreDocument::class,
            'food_store_id',
            (int) $store->id,
            'uploads/food/documents/stores/'.$store->id,
            $store
        );
    }

    /**
     * Merge needed-document types with uploaded rows.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $neededQuery
     * @param  \Illuminate\Support\Collection  $uploadedByDocId
     * @return list<array<string, mixed>>
     */
    private function buildDocumentList($neededQuery, $uploadedByDocId): array
    {
        return $neededQuery
            ->where('active', true)
            ->orderBy('name')
            ->get()
            ->map(function ($doc) use ($uploadedByDocId) {
                $row = $uploadedByDocId->get($doc->id);

                return [
                    'id' => $doc->id,
                    'name' => $doc->name,
                    'doc_type' => $doc->doc_type,
                    'image_type' => $doc->image_type,
                    'has_identify_number' => $doc->has_identify_number,
                    'has_expiry_date' => $doc->has_expiry_date,
                    'is_required' => $doc->is_required,
                    'document_name_front' => $doc->document_name_front,
                    'document_name_back' => $doc->document_name_back,
                    'uploaded' => (bool) $row,
                    'identify_number' => $row?->identify_number,
                    'expiry_date' => $row?->expiry_date?->format('Y-m-d'),
                    'document_status' => $row?->document_status,
                    'comment' => $row?->comment,
                    'image' => $row?->image_url,
                    'back_image' => $row?->back_image_url,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Store or replace an uploaded document image (and optional back image).
     */
    private function uploadDocument(
        Request $request,
        int $documentId,
        $neededQuery,
        string $uploadedModel,
        string $entityKey,
        int $entityValue,
        string $uploadPath,
        Model $entity
    ): JsonResponse {
        $document = $neededQuery->findOrFail($documentId);

        $existing = $uploadedModel::query()
            ->where($entityKey, $entityValue)
            ->where('document_id', $documentId)
            ->first();

        $backImageRules = 'nullable|image|max:4096';
        if ($document->image_type === 'front_and_back' && ! $existing?->back_image && ! $request->hasFile('back_image')) {
            $backImageRules = 'required|image|max:4096';
        }

        $validated = $request->validate([
            'identify_number' => $document->has_identify_number ? 'required|string|max:255' : 'nullable|string|max:255',
            'expiry_date' => $document->has_expiry_date ? 'required|date' : 'nullable|date',
            'image' => 'required|image|max:4096',
            'back_image' => $backImageRules,
        ]);

        $payload = [
            $entityKey => $entityValue,
            'document_id' => $documentId,
            'identify_number' => $validated['identify_number'] ?? null,
            'expiry_date' => ! empty($validated['expiry_date'])
                ? Carbon::parse($validated['expiry_date'])->toDateTimeString()
                : null,
            'image' => $this->storeDocumentFile($request->file('image'), $uploadPath),
        ];

        if ($request->hasFile('back_image')) {
            $payload['back_image'] = $this->storeDocumentFile($request->file('back_image'), $uploadPath);
        } elseif ($existing?->back_image) {
            $payload['back_image'] = $existing->getRawOriginal('back_image');
        }

        if ($existing) {
            $this->deleteDocumentFile($uploadPath, $existing->getRawOriginal('image'));
            if ($existing->getRawOriginal('back_image') && $request->hasFile('back_image')) {
                $this->deleteDocumentFile($uploadPath, $existing->getRawOriginal('back_image'));
            }

            $payload['document_status'] = DriverDocumentStatus::REUPLOADED_AND_WAITING_FOR_APPROVAL;
            $existing->update($payload);
        } else {
            $payload['document_status'] = DriverDocumentStatus::UPLOADED_AND_WAITING_FOR_APPROVAL;
            $uploadedModel::create($payload);
        }

        if ($entity->status === 'pending') {
            $entity->update(['status' => 'documents_submitted']);
        }

        return response()->json([
            'success' => true,
            'message' => 'Document uploaded successfully.',
        ], 201);
    }

    /** Store a document image on the local disk and return its filename. */
    private function storeDocumentFile($file, string $uploadPath): string
    {
        $filename = Str::uuid()->toString().'.'.$file->getClientOriginalExtension();
        $file->storeAs($uploadPath, $filename, 'local');

        return $filename;
    }

    /** Delete a document image from the local disk when present. */
    private function deleteDocumentFile(string $uploadPath, ?string $filename): void
    {
        if (! $filename) {
            return;
        }

        Storage::disk('local')->delete($uploadPath.'/'.$filename);
    }
}
