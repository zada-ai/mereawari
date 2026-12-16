<?php

namespace Modules\WhatsApp\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\WhatsApp\Models\WhatsAppAccount;
use Modules\WhatsApp\Models\WhatsAppTemplate;
use Modules\WhatsApp\Services\WhatsAppTemplateSyncService;
use Throwable;

class TemplateController extends Controller
{
    public function __construct(
        protected WhatsAppTemplateSyncService $sync,
    ) {}

    public function index(): Response
    {
        return Inertia::render('whatsapp/admin/templates/index', [
            'app_for' => config('whatsapp.app_for'),
            'notification_events' => config('whatsapp.notification_events', []),
        ]);
    }

    public function list(Request $request): JsonResponse
    {
        $limit = (int) $request->input('limit', 10);
        $search = trim((string) $request->input('search', ''));

        $query = WhatsAppTemplate::query()->latest('id');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('body', 'like', "%{$search}%");
            });
        }

        $results = $query->paginate($limit);

        return response()->json([
            'results' => $results->items(),
            'paginator' => $results,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        if (config('whatsapp.app_for') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'language' => ['required', 'string', 'max:16'],
            'category' => ['nullable', 'string', 'max:64'],
            'event_key' => ['nullable', Rule::in(config('whatsapp.notification_events', []))],
            'body' => ['nullable', 'string'],
            'status' => ['required', Rule::in(['draft', 'approved', 'rejected', 'paused'])],
            'components' => ['nullable', 'array'],
        ]);

        $template = WhatsAppTemplate::query()->create($data);

        return response()->json([
            'successMessage' => 'Template created.',
            'template' => $template,
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        if (config('whatsapp.app_for') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $template = WhatsAppTemplate::query()->findOrFail($id);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'language' => ['required', 'string', 'max:16'],
            'category' => ['nullable', 'string', 'max:64'],
            'event_key' => ['nullable', Rule::in(config('whatsapp.notification_events', []))],
            'body' => ['nullable', 'string'],
            'status' => ['required', Rule::in(['draft', 'approved', 'rejected', 'paused'])],
            'components' => ['nullable', 'array'],
        ]);

        $template->update($data);

        return response()->json([
            'successMessage' => 'Template updated.',
            'template' => $template->fresh(),
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        if (config('whatsapp.app_for') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        WhatsAppTemplate::query()->findOrFail($id)->delete();

        return response()->json(['successMessage' => 'Template deleted.']);
    }

    /**
     * Pulls the WABA's real templates + approval status from Meta into the local table.
     */
    public function sync(): JsonResponse
    {
        if (config('whatsapp.app_for') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $account = WhatsAppAccount::query()->where('is_active', true)->latest('id')->first();
        if (! $account) {
            return response()->json(['alertMessage' => 'No active WhatsApp account configured.'], 422);
        }

        try {
            $count = $this->sync->syncFromMeta($account);
        } catch (Throwable $e) {
            Log::channel('whatsapp')->error('Template sync from Meta failed', [
                'account_id' => $account->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json(['alertMessage' => 'Could not sync templates from Meta. Please check the WhatsApp log for details.'], 422);
        }

        return response()->json(['successMessage' => "Synced {$count} template(s) from Meta."]);
    }
}
