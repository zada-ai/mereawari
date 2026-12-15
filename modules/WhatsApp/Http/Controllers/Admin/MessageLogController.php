<?php

namespace Modules\WhatsApp\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\WhatsApp\Models\WhatsAppMessage;

class MessageLogController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('whatsapp/admin/message-logs/index', [
            'app_for' => config('whatsapp.app_for'),
        ]);
    }

    public function list(Request $request): JsonResponse
    {
        $limit = (int) $request->input('limit', 10);
        $search = trim((string) $request->input('search', ''));
        $direction = $request->input('direction');
        $status = $request->input('status');

        $query = WhatsAppMessage::query()->with('session:id,phone')->latest('id');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('wamid', 'like', "%{$search}%")
                    ->orWhere('from_phone', 'like', "%{$search}%")
                    ->orWhere('to_phone', 'like', "%{$search}%")
                    ->orWhere('error', 'like', "%{$search}%");
            });
        }

        if (filled($direction)) {
            $query->where('direction', $direction);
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
}
