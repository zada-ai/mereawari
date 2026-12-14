<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ExportsCsv;
use App\Http\Controllers\Web\BaseController;
use App\Models\Admin\LandingSubscriber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Admin list of newsletter subscribers from the landing page. */
class LandingSubscriberController extends BaseController
{
    use ExportsCsv;

    public function index()
    {
        return Inertia::render('pages/landing-cms/newsletter/index', ['app_for' => env('APP_FOR')]);
    }

    public function list(Request $request)
    {
        $paginator = $this->filtered($request)->latest('id')->paginate(min((int) $request->input('limit', 15), 100));

        return response()->json([
            'results' => $paginator->items(),
            'paginator' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
            ],
            'counts' => [
                'active' => LandingSubscriber::whereNull('unsubscribed_at')->count(),
                'unsubscribed' => LandingSubscriber::whereNotNull('unsubscribed_at')->count(),
            ],
        ]);
    }

    public function toggle($id)
    {
        $subscriber = LandingSubscriber::findOrFail($id);
        $subscriber->update(['unsubscribed_at' => $subscriber->unsubscribed_at ? null : now()]);

        return response()->json(['subscriber' => $subscriber->fresh()]);
    }

    public function destroy($id)
    {
        LandingSubscriber::findOrFail($id)->delete();

        return response()->json(['status' => 'deleted']);
    }

    public function export(Request $request)
    {
        $rows = $this->filtered($request)->orderBy('id')->cursor()->map(fn (LandingSubscriber $s) => [
            $s->email, $s->locale, $s->created_at?->format('Y-m-d H:i'), $s->unsubscribed_at ? 'unsubscribed' : 'subscribed',
        ]);

        return $this->csv('newsletter-subscribers-' . now()->format('Ymd') . '.csv', ['Email', 'Language', 'Subscribed on', 'Status'], $rows);
    }

    private function filtered(Request $request): Builder
    {
        return LandingSubscriber::query()
            ->when($request->input('status') === 'active', fn ($q) => $q->whereNull('unsubscribed_at'))
            ->when($request->input('status') === 'unsubscribed', fn ($q) => $q->whereNotNull('unsubscribed_at'))
            ->when(filled($request->input('search')), fn ($q) => $q->where('email', 'like', '%' . addcslashes((string) $request->input('search'), '%_\\') . '%'));
    }
}
