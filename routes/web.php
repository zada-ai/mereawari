<?php

use App\Http\Controllers\OwnerDashBoardController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\Web\Auth\LoginController;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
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
Route::get('optimize-clear', function() {
    Artisan::call('optimize:clear');
    return 'Application cache cleared';
});


 Route::get('login-with-firt-user',function(){
    $user = \App\Models\User::first();
    if($user){
        auth()->login($user);
        return redirect()->route('dashboard');
    }else{
        return redirect()->route('login');
    }
})->name('login.with.first.user');
Route::namespace('Web')->group(function () {

    // All the folder based web routes
    include_route_files('web');

});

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
            Route::get('/', [SettingController::class, 'FranchiserReferralSettings'])->name('settings.franchiserIndex');
            Route::post('/update', [SettingController::class, 'updateFranchiserReferralSettings'])->name('settings.franchiserUpdate');
            Route::post('/toggle', [SettingController::class, 'updateFranchiserReferralToggle'])->name('settings.franchiserToggle');
        });
        Route::group(['prefix' => 'franchiser-referral-tracking', 'middleware' => 'permission:franchiser-referral-tracking-view'], function () {
            Route::get('/', [SettingController::class, 'franchiserReferralTracking'])->name('settings.franchiserTracking');
        });
        Route::get('/my-franchiser-referrals', [OwnerDashBoardController::class, 'myFranchiserReferrals'])->name('owner.myFranchiserReferrals');
    });

    Route::get('/status', function() {
        return response()->json(['status' => 'Application is running']);
    });

    Route::get('/healthcheck', function() {
        return response()->json(['status' => 'Healthy']);
    });

    Route::get('/test-onboarding', function() {
        try {
            $onboarding = \App\Models\Admin\Onboarding::where('screen', 'user')->get();
            return response()->json([
                'php_version' => PHP_VERSION,
                'status' => 'ok',
                'count' => $onboarding->count(),
                'data' => $onboarding,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'php_version' => PHP_VERSION,
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 500);
        }
    });

    Route::fallback(function () {

        if (request()->is('api/*')) {
            return response()->json(['message' => 'Not Found'], 404);
        }
    
        return Inertia::render('pages/404');
    });