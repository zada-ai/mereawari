<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ExportsCsv;
use App\Http\Controllers\Web\BaseController;
use App\Models\Admin\LandingApplication;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Admin inbox for seller and delivery partner applications from the landing page. */
class LandingApplicationController extends BaseController
{
    use ExportsCsv;

    public function index()
    {
        return Inertia::render('pages/landing-cms/applications/index', [
            'statuses' => LandingApplication::STATUSES,
            'app_for' => env('APP_FOR'),
        ]);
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
            'counts' => LandingApplication::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }

    public function update(Request $request, $id)
    {
        $application = LandingApplication::findOrFail($id);

        $data = $request->validate([
            'status' => ['required', Rule::in(LandingApplication::STATUSES)],
            'notes' => 'nullable|string|max:5000',
        ]);

        $application->update($data);

        return response()->json(['application' => $application->fresh()]);
    }

    public function destroy($id)
    {
        LandingApplication::findOrFail($id)->delete();

        return response()->json(['status' => 'deleted']);
    }

    public function export(Request $request)
    {
        $rows = $this->filtered($request)->orderBy('id')->cursor()->map(fn (LandingApplication $a) => [
            $a->id, $a->created_at?->format('Y-m-d H:i'), $a->type, $a->status, $a->name, $a->phone, $a->email,
            $a->city, $a->business, $a->module, $a->message, $a->notes,
        ]);

        return $this->csv('landing-applications-' . now()->format('Ymd') . '.csv', [
            'ID', 'Received', 'Type', 'Status', 'Name', 'Phone', 'Email', 'City', 'Store or vehicle', 'Module', 'Message', 'Notes',
        ], $rows);
    }

    private function filtered(Request $request): Builder
    {
        return LandingApplication::query()
            ->when(in_array($request->input('type'), LandingApplication::TYPES, true), fn ($q) => $q->where('type', $request->input('type')))
            ->when(in_array($request->input('status'), LandingApplication::STATUSES, true), fn ($q) => $q->where('status', $request->input('status')))
            ->when(filled($request->input('search')), function ($q) use ($request) {
                $term = '%' . addcslashes((string) $request->input('search'), '%_\\') . '%';
                $q->where(fn ($w) => $w->where('name', 'like', $term)->orWhere('phone', 'like', $term)->orWhere('email', 'like', $term)->orWhere('city', 'like', $term));
            });
    }
}
