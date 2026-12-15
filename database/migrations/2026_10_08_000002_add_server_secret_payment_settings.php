<?php

use App\Models\ThirdPartySetting;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /** Server-side verification keys for gateways whose checkout widget only holds a public key. */
    private array $settings = [
        'flutter_wave_test_server_secret_key' => 'Enter Flutter-Wave Test Secret Key',
        'flutter_wave_production_server_secret_key' => 'Enter Flutter-Wave Live Secret Key',
        'khalti_pay_test_server_secret_key' => 'Enter Khalti Pay Test Server Secret Key',
        'khalti_pay_live_server_secret_key' => 'Enter Khalti Pay Live Server Secret Key',
    ];

    public function up()
    {
        foreach ($this->settings as $name => $value) {
            ThirdPartySetting::firstOrCreate(['module' => 'payment', 'name' => $name], ['value' => $value]);
        }
    }

    public function down()
    {
        ThirdPartySetting::where('module', 'payment')->whereIn('name', array_keys($this->settings))->delete();
    }
};
