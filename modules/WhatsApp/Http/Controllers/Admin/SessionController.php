<?php

namespace Modules\WhatsApp\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\WhatsApp\Models\WhatsAppSession;

class SessionController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('whatsapp/admin/sessions/index', [
            'app_for' => config('whatsapp.app_for'),
        ]);
    }

    public function list(Request $request): JsonResponse
    {
        $limit = (int) $request->input('limit', 10);
        $search = trim((string) $request->input('search', ''));
        $status = $request->input('status');

        $query = WhatsAppSession::query()
            ->with(['flow:id,code,name', 'user:id,name,mobile'])
            ->latest('id');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('phone', 'like', "%{$search}%")
                    ->orWhere('id', $search);
            });
        }

        if (filled($status)) {
            $query->where('status', $status);
        }

        $results = $query->paginate($limit);

        return response()->json([
            'results' => $results->items(),
            'paginator' => $results,
        ]);
    }

    public function show(int $id): Response
    {
        $session = WhatsAppSession::query()
            ->with(['flow', 'step', 'user:id,name,mobile,email', 'variables', 'account:id,name,mode'])
            ->findOrFail($id);

        return Inertia::render('whatsapp/admin/sessions/show', [
            'app_for' => config('whatsapp.app_for'),
            'session' => $session,
        ]);
    }
}
