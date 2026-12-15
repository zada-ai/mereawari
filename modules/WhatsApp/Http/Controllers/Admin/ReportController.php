<?php

namespace Modules\WhatsApp\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Request\RequestRating;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Modules\WhatsApp\Models\ConversationLog;
use Modules\WhatsApp\Models\WhatsAppMessage;
use Modules\WhatsApp\Models\WhatsAppSession;

class ReportController extends Controller
{
    public function index(Request $request): Response
    {
        $period = $this->resolvePeriod($request->input('preset', '30d'), $request->input('date_from'), $request->input('date_to'));

        return Inertia::render('whatsapp/admin/reports/index', [
            'app_for' => config('whatsapp.app_for'),
            'filters' => $period,
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $period = $this->resolvePeriod($request->input('preset', '30d'), $request->input('date_from'), $request->input('date_to'));
        $from = Carbon::parse($period['date_from'])->startOfDay();
        $to = Carbon::parse($period['date_to'])->endOfDay();

        return response()->json([
            'filters' => $period,
            'summary' => $this->summary($from, $to),
            'daily' => $this->daily($from, $to),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function summary(Carbon $from, Carbon $to): array
    {
        $range = [$from, $to];

        $sessionsStarted = WhatsAppSession::query()->whereBetween('started_at', $range)->count();
        $messagesIn = WhatsAppMessage::query()->where('direction', 'inbound')->whereBetween('created_at', $range)->count();
        $messagesOut = WhatsAppMessage::query()->where('direction', 'outbound')->whereBetween('created_at', $range)->count();

        $rideLogs = ConversationLog::query()
            ->where('event', 'ride_created')
            ->whereBetween('created_at', $range)
            ->get(['context']);

        $bookingsTaxi = $rideLogs->filter(fn ($log) => data_get($log->context, 'transport_type') === 'taxi')->count();
        $bookingsDelivery = $rideLogs->filter(fn ($log) => data_get($log->context, 'transport_type') === 'delivery')->count();

        $handoffs = ConversationLog::query()
            ->where('event', 'handoff_started')
            ->whereBetween('created_at', $range)
            ->count();

        $requestIds = $rideLogs->pluck('context')->map(fn ($context) => data_get($context, 'request_id'))->filter()->values();
        $avgRating = $requestIds->isEmpty()
            ? null
            : RequestRating::query()->whereIn('request_id', $requestIds)->where('user_rating', true)->avg('rating');

        return [
            'sessions_started' => $sessionsStarted,
            'messages_in' => $messagesIn,
            'messages_out' => $messagesOut,
            'bookings_taxi' => $bookingsTaxi,
            'bookings_delivery' => $bookingsDelivery,
            'handoffs' => $handoffs,
            'avg_rating' => $avgRating !== null ? round($avgRating, 2) : null,
        ];
    }

    /**
     * @return list<array{day: string, sessions: int, bookings: int}>
     */
    protected function daily(Carbon $from, Carbon $to): array
    {
        $sessionsByDay = WhatsAppSession::query()
            ->selectRaw('DATE(started_at) as day, COUNT(*) as total')
            ->whereBetween('started_at', [$from, $to])
            ->groupBy('day')
            ->pluck('total', 'day');

        $bookingsByDay = ConversationLog::query()
            ->selectRaw('DATE(created_at) as day, COUNT(*) as total')
            ->where('event', 'ride_created')
            ->whereBetween('created_at', [$from, $to])
            ->groupBy('day')
            ->pluck('total', 'day');

        $days = [];
        $cursor = $from->copy()->startOfDay();
        while ($cursor->lte($to)) {
            $key = $cursor->toDateString();
            $days[] = [
                'day' => $key,
                'sessions' => (int) ($sessionsByDay[$key] ?? 0),
                'bookings' => (int) ($bookingsByDay[$key] ?? 0),
            ];
            $cursor->addDay();
        }

        return $days;
    }

    /**
     * @return array{preset: string, date_from: string, date_to: string, label: string}
     */
    protected function resolvePeriod(string $preset, ?string $dateFrom, ?string $dateTo): array
    {
        $today = Carbon::today();

        if ($preset === 'custom' && $dateFrom && $dateTo) {
            $from = Carbon::parse($dateFrom)->startOfDay();
            $to = Carbon::parse($dateTo)->endOfDay();
            if ($from->gt($to)) {
                [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
            }

            return [
                'preset' => 'custom',
                'date_from' => $from->toDateString(),
                'date_to' => $to->toDateString(),
                'label' => $from->toDateString().' → '.$to->toDateString(),
            ];
        }

        return match ($preset) {
            'today' => [
                'preset' => 'today',
                'date_from' => $today->toDateString(),
                'date_to' => $today->toDateString(),
                'label' => 'Today',
            ],
            '7d' => [
                'preset' => '7d',
                'date_from' => $today->copy()->subDays(6)->toDateString(),
                'date_to' => $today->toDateString(),
                'label' => 'Last 7 days',
            ],
            'mtd' => [
                'preset' => 'mtd',
                'date_from' => $today->copy()->startOfMonth()->toDateString(),
                'date_to' => $today->toDateString(),
                'label' => 'Month to date',
            ],
            default => [
                'preset' => '30d',
                'date_from' => $today->copy()->subDays(29)->toDateString(),
                'date_to' => $today->toDateString(),
                'label' => 'Last 30 days',
            ],
        };
    }
}
