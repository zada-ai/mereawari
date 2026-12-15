<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Web\BaseController;
use Illuminate\Http\Request;
use App\Models\User;
use App\Base\Constants\Masters\WalletRemarks;
use App\Models\Payment\UserWallet;
use App\Models\Payment\DriverWallet;
use App\Models\Payment\OwnerWallet;
use App\Models\Payment\OwnerWalletHistory;
use App\Models\Payment\UserWalletHistory;
use App\Models\Payment\DriverWalletHistory;
use App\Models\Admin\Subscription;
use App\Models\Admin\SubscriptionDetail;
use App\Base\Constants\Masters\PushEnums;
use App\Jobs\Notifications\SendPushNotification;
use Kreait\Firebase\Contract\Database;
use App\Base\Constants\Auth\Role;
use Carbon\Carbon;
use App\Models\Request\Request as RequestModel;
use MercadoPago\MercadoPagoConfig;
use MercadoPago\Client\Preference\PreferenceClient;
use MercadoPago\Exceptions\MPApiException;
use MercadoPago\Client\Payment\PaymentClient;
use MercadoPago\Resources\Payment;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Http;
use App\Http\Controllers\PaymentGatewayController;

class OpenPixController extends PaymentGatewayController
{
    protected $database;


    public function __construct(Database $database)
    {
        $this->database = $database;
    }

   
    public function openPix(Request $request)
    {
        $environment = get_payment_settings('openpix_environment'); // 'test' or 'live'

        if ($environment === "test") {
            $apiKey = get_payment_settings('openpix_test_api_key');
        } else {
            $apiKey = get_payment_settings('openpix_live_api_key');
        }
        $payment = $this->storePayment($request->all());
        $transaction_id = $payment->id;

        $user = User::find($payment->user_id);
        $plan_id = $payment->plan_id;
        $payment_for = $payment->payment_for;
        $amount = (float) $payment->amount;
        $currency = "BRL";

        $payer = [
            "name" => $user->name ?? 'Guest',
            "email" => $user->email ?? 'guest@example.com',
        ];

        $description = now()->timestamp . "----" . $payment->id;

        $correlationID = $payment->id;

        try {
            $response = Http::withHeaders([
                'Authorization' => $apiKey,
                'Content-Type' => 'application/json'
            ])->post('https://api.openpix.com.br/api/v1/charge', [
                'correlationID' => $correlationID,
                'value' => intval($amount * 100), // in centavos
                'comment' => $description,
                'customer' => $payer,
            ]);

            $data = $response->json();

            if (isset($data['charge']['qrCodeImage']) && isset($data['charge']['brCode'])) {
                return view('openpix.pix', [
                    'payment' => $data['charge'],
                    'amount' => $amount,
                    'currency' => $currency,
                ]);
            }

            return $this->throwCustomException('Failed to create OpenPix charge. ' . json_encode($data));
        } catch (\Exception $e) {
            return $this->throwCustomException('OpenPix Error: ' . $e->getMessage());
        }
    }


    public function webhook(Request $request)
    {
        // The webhook body is never trusted: it only says WHICH charge to look at. The charge is
        // read back from OpenPix with the server's API key and must be COMPLETED for the right amount.
        $correlationId = $request->input('charge.correlationID')
            ?? $request->input('pix.charge.correlationID')
            ?? null;

        if (!$correlationId) {
            // OpenPix sends a configuration ping when the webhook is registered.
            return response()->json(['success' => true]);
        }

        $payment = $this->getPaymentDetail((string) $correlationId);

        if (!$payment) {
            Log::info('OpenPix webhook for unknown payment', ['correlationID' => $correlationId]);

            return response()->json(['success' => true]);
        }

        if ($payment->status === 'S') {
            return response()->json(['success' => true]);
        }

        if (!$this->verifyAndSettle($payment, \App\Services\Payments\Verifiers\OpenPixVerifier::class, [])) {
            // 4xx so a real provider retries later; a forged call simply gets nothing.
            return response()->json(['success' => false], 422);
        }

        return response()->json(['success' => true]);
    }
}
