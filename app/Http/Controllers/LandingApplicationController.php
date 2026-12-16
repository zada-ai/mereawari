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

        $previousStatus = $application->status;
        $application->update($data);

        $syncMessage = 'Application updated successfully.';
        if ($data['status'] === 'approved' && $previousStatus !== 'approved') {
            try {
                $syncMessage = $this->provisionApprovedApplication($application) ?: $syncMessage;
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error('LandingApplication auto-provision failed: ' . $e->getMessage(), [
                    'application_id' => $application->id,
                ]);
                $syncMessage = 'Application approved, but auto-sync to module failed: ' . $e->getMessage();
            }
        }

        return response()->json([
            'application' => $application->fresh(),
            'sync_message' => $syncMessage,
        ]);
    }

    /**
     * When admin approves a website application, auto-create the corresponding
     * Store Owner + Store (for vendor) or Pending Driver (for rider) in the real module.
     */
    private function provisionApprovedApplication(LandingApplication $application): ?string
    {
        $cleanPhone = preg_replace('/[^0-9+]/', '', (string) $application->phone);
        $countryId = \App\Models\Country::active()->where('code', get_settings('default_country_code_for_mobile_app') ?: 'PK')->value('id')
            ?? \App\Models\Country::active()->value('id');
        $serviceLocationId = \App\Models\Admin\ServiceLocation::active()->where('country', $countryId)->value('id')
            ?? \App\Models\Admin\ServiceLocation::active()->value('id');

        if ($application->type === 'rider') {
            $existingDriver = \App\Models\Admin\Driver::where('mobile', $cleanPhone)->first();
            if ($existingDriver) {
                return 'Application approved (driver already exists in Drivers list).';
            }

            \Illuminate\Support\Facades\DB::transaction(function () use ($application, $cleanPhone, $countryId, $serviceLocationId) {
                $user = \App\Models\User::create([
                    'name' => $application->name,
                    'email' => $application->email ?: null,
                    'mobile' => $cleanPhone,
                    'mobile_confirmed' => true,
                    'password' => bcrypt(\Illuminate\Support\Str::random(12)),
                    'refferal_code' => \Illuminate\Support\Str::random(6),
                    'country' => $countryId,
                    'active' => true,
                ]);
                $user->attachRole(\App\Base\Constants\Auth\Role::DRIVER);

                $driver = \App\Models\Admin\Driver::create([
                    'user_id' => $user->id,
                    'service_location_id' => $serviceLocationId,
                    'name' => $application->name,
                    'mobile' => $cleanPhone,
                    'email' => $application->email ?: null,
                    'city' => $application->city ?: null,
                    'country' => $countryId,
                    'car_model' => $application->business ?: null,
                    'uuid' => function_exists('driver_uuid') ? driver_uuid() : (string) \Illuminate\Support\Str::uuid(),
                    'active' => false,
                    'approve' => false,
                ]);
                $driver->driverWallet()->create(['amount_added' => 0]);
                $driver->user->rewardPoint()->create(['amount' => 0]);
            });

            return 'Application approved & added to Pending Drivers!';
        }

        // Vendor -> Store Owner + Store in matching vertical
        $rawMod = strtolower(trim((string) $application->module));
        $verticalMap = [
            'food' => 'food_delivery',
            'food_delivery' => 'food_delivery',
            'grocery' => 'grocery',
            'grocery_delivery' => 'grocery',
            'pharmacy' => 'pharmacy',
            'pharmacy_delivery' => 'pharmacy',
            'ecommerce' => 'ecommerce',
        ];
        $vertical = $verticalMap[$rawMod] ?? 'food_delivery';

        $ownerModelMap = [
            'food_delivery' => [\Modules\FoodDelivery\Models\FoodStoreOwner::class, \Modules\FoodDelivery\Models\FoodStore::class, 'Food Delivery'],
            'grocery' => [\Modules\Grocery\Models\GroceryStoreOwner::class, \Modules\Grocery\Models\GroceryStore::class, 'Grocery'],
            'pharmacy' => [\Modules\Pharmacy\Models\PharmacyStoreOwner::class, \Modules\Pharmacy\Models\PharmacyStore::class, 'Pharmacy'],
            'ecommerce' => [\Modules\Ecommerce\Models\EcommerceStoreOwner::class, \Modules\Ecommerce\Models\EcommerceStore::class, 'Ecommerce'],
        ];
        [$ownerClass, $storeClass, $label] = $ownerModelMap[$vertical];

        $existingUser = \App\Models\User::belongsToRole(\App\Base\Constants\Auth\Role::STORE_OWNER)
            ->where(function ($q) use ($cleanPhone, $application) {
                $q->where('mobile', $cleanPhone);
                if (! empty($application->email)) {
                    $q->orWhere('email', $application->email);
                }
            })
            ->first();

        if ($existingUser && $ownerClass::where('user_id', $existingUser->id)->exists()) {
            return "Application approved (Store Owner already exists in {$label}).";
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($application, $cleanPhone, $countryId, $serviceLocationId, $vertical, $ownerClass, $storeClass, $existingUser) {
            $user = $existingUser;
            if (! $user) {
                $user = \App\Models\User::create([
                    'name' => $application->name,
                    'email' => $application->email ?: ('vendor_' . preg_replace('/[^0-9]/', '', $cleanPhone) . '@mereswari.com'),
                    'mobile' => $cleanPhone,
                    'country' => $countryId,
                    'password' => bcrypt(\Illuminate\Support\Str::random(12)),
                    'active' => true,
                ]);
                $user->attachRole(\App\Base\Constants\Auth\Role::STORE_OWNER);
            }

            $storeName = $application->business ?: ($application->name . ' Store');

            $ownerClass::create([
                'user_id' => $user->id,
                'company_name' => $storeName,
                'approve' => false,
                'active' => true,
                'status' => 'pending',
            ]);

            if ($serviceLocationId) {
                $storePayload = [
                    'user_id' => $user->id,
                    'name' => $storeName,
                    'slug' => $storeClass::uniqueSlug($storeName),
                    'service_location_id' => $serviceLocationId,
                    'address' => $application->city ?: 'Pending address',
                    'city' => $application->city ?: null,
                    'description' => $application->message ?: null,
                    'minimum_order_value' => 0,
                    'preparation_time_mins' => 20,
                    'auto_accept_orders' => false,
                    'is_open' => true,
                    'approve' => false,
                    'active' => false,
                    'status' => 'pending',
                ];
                if ($vertical !== 'ecommerce') {
                    $storePayload['delivery_radius_km'] = 10;
                    $storePayload['delivery_fee_type'] = 'flat';
                    $storePayload['delivery_fee_flat'] = 0;
                }
                if ($vertical === 'food_delivery') {
                    $storePayload['phone'] = $cleanPhone;
                    $storePayload['email'] = $user->email;
                }
                $storeClass::create($storePayload);
            }
        });

        return "Application approved & added to {$label} Store Owners & Stores!";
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
