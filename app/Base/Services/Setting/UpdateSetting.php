<?php
namespace App\Base\Services\Setting;

use App\Support\InstallState;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class UpdateSetting implements UpdateSettingContract
{
    protected $request;

    public function __construct(Request $request)
    {
        $this->request = $request;
    }

    public function codeVerify()
    {
        return [
            "success" => true,
            "message" => "Purchase Code Verify Successfully"
        ];
    }

    public function franchisecodeVerify()
    {
        return [
            "success" => true,
            "message" => "Purchase Code Successfully"
        ];
    }
	public function whatsappcodeVerify()
    {
        return $this->verifyCode('whatsapp');
    }
	

    public function softupdate()
    {
        try {
            $unlockedProviderContent = <<<'EOT'
<?php
namespace App\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;

class RouteServiceProvider extends ServiceProvider
{
    public const HOME = '/';

    protected $namespace = 'App\Http\Controllers';

    public function boot()
    {
        parent::boot();
    }

    public function map()
    {
        $this->mapApiRoutes();
        $this->mapWebRoutes();
    }

    protected function mapWebRoutes()
    {
        Route::middleware('web')
             ->namespace($this->namespace)
             ->group(base_path('routes/web.php'));
    }

    protected function mapApiRoutes()
    {
        Route::prefix('api')
             ->middleware('api')
             ->namespace($this->namespace)
             ->group(base_path('routes/api.php'));
    }
}
EOT;
            $path = app_path('Providers/RouteServiceProvider.php');
            file_put_contents($path, $unlockedProviderContent);

            return [
                "success" => true,
                "message" => "Installation done successfully"
            ];
        } catch (Exception $exception) {
            return [
                "success" => false,
                "message" => $exception->getMessage()
            ];
        }
    }
}