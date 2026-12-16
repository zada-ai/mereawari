<?php

namespace Modules\WhatsApp\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\WhatsApp\Jobs\SendWhatsAppMessageJob;
use Modules\WhatsApp\Models\WhatsAppMessage;
use Modules\WhatsApp\Models\WhatsAppSession;
use Modules\WhatsApp\Services\WhatsAppSessionService;

class ConversationController extends Controller
{
    public function __construct(
        protected WhatsAppSessionService $sessions,
    ) {}

    public function index(): Response
    {
        return Inertia::render('whatsapp/admin/conversations/index', [
            'app_for' => config('whatsapp.app_for'),
        ]);
    }

    public function list(Request $request): JsonResponse
    {
        $limit = (int) $request->input('limit', 10);
        $search = trim((string) $request->input('search', ''));

        $query = WhatsAppSession::query()
            ->withCount('messages')
            ->with(['flow:id,code,name'])
            ->latest('last_message_at');

        if ($search !== '') {
            $query->where('phone', 'like', "%{$search}%");
        }

        $results = $query->paginate($limit);

        return response()->json([
            'results' => $results->items(),
            'paginator' => $results,
        ]);
    }

    public function show(int $id): Response
    {
        $session = WhatsAppSession::query()->with(['flow', 'step', 'handoffAgent:id,name'])->findOrFail($id);

        return Inertia::render('whatsapp/admin/conversations/show', [
            'app_for' => config('whatsapp.app_for'),
            'session' => $session,
            'messages' => $this->loadMessages($id),
        ]);
    }

    /**
     * Lightweight JSON endpoint the show page polls while open, so new inbound messages (and a
     * status flip out of human_handoff from elsewhere) show up without a full page reload.
     */
    public function messages(int $id): JsonResponse
    {
        $session = WhatsAppSession::query()->findOrFail($id);

        return response()->json([
            'status' => $session->status,
            'messages' => $this->loadMessages($id),
        ]);
    }

    public function takeover(int $id): JsonResponse
    {
        $session = WhatsAppSession::query()->findOrFail($id);
        $session = $this->sessions->startHandoff($session, (int) auth()->id());

        return response()->json(['status' => $session->status]);
    }

    public function resume(int $id): JsonResponse
    {
        $session = WhatsAppSession::query()->findOrFail($id);
        $session = $this->sessions->resumeBot($session);

        return response()->json(['status' => $session->status]);
    }

    public function reply(Request $request, int $id): JsonResponse
    {
        $session = WhatsAppSession::query()->findOrFail($id);

        if ($session->status !== 'human_handoff') {
            throw ValidationException::withMessages([
                'body' => 'Take over this conversation before replying.',
            ]);
        }

        $data = $request->validate([
            'body' => 'required|string|max:4096',
        ]);

        SendWhatsAppMessageJob::dispatch($session->whatsapp_account_id, $session->id, 'text', [
            'body' => $data['body'],
            'is_agent' => true,
            'agent_id' => auth()->id(),
        ]);

        return response()->json(['ok' => true]);
    }

    protected function loadMessages(int $sessionId)
    {
        return WhatsAppMessage::query()
            ->where('session_id', $sessionId)
            ->orderBy('created_at')
            ->limit(500)
            ->get(['id', 'direction', 'type', 'status', 'payload', 'error', 'created_at', 'wamid', 'is_agent', 'agent_id']);
    }
}
