<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Web\Auth\LoginController;
use App\Models\Setting;
use Inertia\Inertia;


/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/
/*
 * These routes use the root namespace 'App\Http\Controllers\Web'.
 */
Route::namespace('Web')->group(function () {

    // All the folder based web routes
    include_route_files('web');

});

// Lets a signed-in user who hit a 403 sign out and log in as someone else.
Route::post('/switch-account', function (Request $request) {
    // Customers go back to the customer login; dispatchers, store owners and
    // every other staff role go to the admin login.
    $isCustomer = auth('web')->user()?->hasRole('user') ?? false;

    auth('web')->logout();
    $request->session()->invalidate();
    $request->session()->regenerateToken();

    if ($isCustomer) {
        return redirect(\App\Support\FoodDeliveryAuthRedirect::customerLoginPath());
    }

    $target = (string) $request->input('target', '/');
    // Same-site relative paths only, to avoid an open redirect.
    if ($target !== '/' && preg_match('#^/(?!/)[^\\\\\r\n]*$#', $target)) {
        $request->session()->put('url.intended', url($target));
    }

    return redirect(\App\Support\FoodDeliveryAuthRedirect::adminLoginPath());
})->name('switch-account');

Route::middleware(['auth:sanctum', config('jetstream.auth_session')])->group(function () {

   
    Route::post('/set-locale', function (Request $request) {session(['selectedLocale' => $request->locale]);
        return response()->json(['status' => 'success']);
    });


});
    

    Route::middleware('guest')->get('/mi-admin',  [LoginController::class,'adminLogin'])->name('login.admin');

    Route::group(['prefix'=>'login','middleware'=>'redirect_dynamic_login'],function(){

        // GET /login: middleware redirects to login/user (customer login)
        Route::get('/', function () {
            $segment = trim((string) (Setting::where('name', 'user_login')->value('value') ?? '')) ?: 'user';
            return redirect('login/' . $segment);
        })->name('login');

        Route::middleware('guest')->get('/{redirect}',  [LoginController::class,'dynamicLoginUrl'])->name('login.{redirect}');

    });

   

    // Route::any('/{page?}', function () {
    //     return Inertia::render('pages/404'); // Assuming you have a Vue component for 404 at `resources/js/Pages/pages/404.vue`
    // })->where('page', '.*');


    


    // Franchiser Referral Settings routes
    Route::middleware(['auth:sanctum', config('jetstream.auth_session')])->group(function () {
        Route::group(['prefix' => 'franchiser-referral-settings', 'middleware' => 'permission:franchiser-referral-settings-view'], function () {
            Route::get('/', [\App\Http\Controllers\SettingController::class, 'FranchiserReferralSettings'])->name('settings.franchiserIndex');
            Route::post('/update', [\App\Http\Controllers\SettingController::class, 'updateFranchiserReferralSettings'])->name('settings.franchiserUpdate');
            Route::post('/toggle', [\App\Http\Controllers\SettingController::class, 'updateFranchiserReferralToggle'])->name('settings.franchiserToggle');
        });
        Route::group(['prefix' => 'franchiser-referral-tracking', 'middleware' => 'permission:franchiser-referral-tracking-view'], function () {
            Route::get('/', [\App\Http\Controllers\SettingController::class, 'franchiserReferralTracking'])->name('settings.franchiserTracking');
        });
        Route::get('/my-franchiser-referrals', [\App\Http\Controllers\OwnerDashBoardController::class, 'myFranchiserReferrals'])->name('owner.myFranchiserReferrals');

        // Jadid Khata POS Integration (Super Admin monitors all; Store Owners manage their own stores)
        Route::prefix('jadid-khata-connections')->group(function () {
            Route::get('/', [\App\Http\Controllers\Web\Admin\JadidKhataConnectionController::class, 'index'])->name('jadid-khata.index');
            Route::post('/', [\App\Http\Controllers\Web\Admin\JadidKhataConnectionController::class, 'store'])->name('jadid-khata.store');
            Route::patch('/{connection}', [\App\Http\Controllers\Web\Admin\JadidKhataConnectionController::class, 'update'])->name('jadid-khata.update');
            Route::post('/{connection}/rotate', [\App\Http\Controllers\Web\Admin\JadidKhataConnectionController::class, 'rotateSecret'])->name('jadid-khata.rotate');
            Route::delete('/{connection}', [\App\Http\Controllers\Web\Admin\JadidKhataConnectionController::class, 'destroy'])->name('jadid-khata.destroy');
        });
    });

    // Public Franchiser QR / Driver registration link (guest-accessible)
    Route::get('/franchiser-driver/create', [\App\Http\Controllers\DashBoardController::class, 'drivercreate'])->name('driver-add');
    Route::post('/storedriver', [\App\Http\Controllers\DriverManagementController::class, 'storedriver'])->name('store-franchiser');

    // Public Front-End Original Store Self-Registration Form (controlled by per-module Admin settings toggles)
    Route::get('/register-store', function () {
        return view('store_register');
    })->name('store.self-register');

    Route::get('/status', function() {
        return response()->json(['status' => 'Application is running']);
    });

    Route::get('/healthcheck', function() {
        return response()->json(['status' => 'Healthy']);
    });

    Route::fallback(function () {
        if (request()->is('api/*')) {
            return response()->json(['message' => 'Not Found'], 404);
        }

        return Inertia::render('pages/404');
    });



