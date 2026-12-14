<?php

namespace App\Helpers\Rides;

use Kreait\Firebase\Contract\Database;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Models\Payment\PaymentRequest;
use App\Models\User;
use App\Base\Constants\Auth\Role;
use App\Models\Request\Request as RequestModel;
use App\Models\Admin\Subscription;
use App\Models\Payment\UserWallet;
use App\Models\Payment\OwnerWallet;
use App\Models\Payment\DriverWallet;
use App\Models\Admin\SubscriptionDetail;
use App\Models\Payment\UserWalletHistory;
use App\Models\Payment\OwnerWalletHistory;
use App\Models\Payment\DriverWalletHistory;
use App\Services\Payments\VerifiedPayment;
use App\Services\Payments\PaymentVerificationException;
use App\Base\Constants\Masters\WalletRemarks;
use App\Jobs\Notifications\SendPushNotification;


trait StorePaymentDetailForRideHelper
{

    protected function validatePay($request)
    {

        if (! empty($request['food_order_id']) && class_exists(\Modules\FoodDelivery\Services\FoodPaymentValidator::class)) {
            $validator = app(\Modules\FoodDelivery\Services\FoodPaymentValidator::class);
            $request = $validator->normalizePaymentParams($request);
            $validator->assertCanPay($request);
        }

        if (! empty($request['courier_order_id']) && class_exists(\Modules\Courier\Services\CourierPaymentValidator::class)) {
            $validator = app(\Modules\Courier\Services\CourierPaymentValidator::class);
            $request = $validator->normalizePaymentParams($request);
            $validator->assertCanPay($request);
        }

        if (! empty($request['grocery_order_id']) && class_exists(\Modules\Grocery\Services\GroceryPaymentValidator::class)) {
            $validator = app(\Modules\Grocery\Services\GroceryPaymentValidator::class);
            $request = $validator->normalizePaymentParams($request);
            $validator->assertCanPay($request);
        }

        if (! empty($request['pharmacy_order_id']) && class_exists(\Modules\Pharmacy\Services\PharmacyPaymentValidator::class)) {
            $validator = app(\Modules\Pharmacy\Services\PharmacyPaymentValidator::class);
            $request = $validator->normalizePaymentParams($request);
            $validator->assertCanPay($request);
        }

        if (! empty($request['ecommerce_order_id']) && class_exists(\Modules\Ecommerce\Services\EcommercePaymentValidator::class)) {
            $validator = app(\Modules\Ecommerce\Services\EcommercePaymentValidator::class);
            $request = $validator->normalizePaymentParams($request);
            $validator->assertCanPay($request);
        }

        $payment = $this->validatePayment($request);

        if(!$payment){

            $payment_params = $request;

            $payment_id = str_random(16);
            $payment_params['id'] = $payment_id;
            $payment_params['status'] = 'P';

            $user = User::find($request['user_id']);

            if(!$user){
                return $this->throwCustomException('User not found');
            }
            $currency = $user->countryDetail->currency_code ?? "PHP";
            $payment_params['currency'] = $currency;

            if (! empty($payment_params['food_order_id']) && empty($payment_params['payment_for'])) {
                $payment_params['payment_for'] = 'food';
            }

            if (! empty($payment_params['courier_order_id']) && empty($payment_params['payment_for'])) {
                $payment_params['payment_for'] = 'courier';
            }

            if (! empty($payment_params['grocery_order_id']) && empty($payment_params['payment_for'])) {
                $payment_params['payment_for'] = 'grocery';
            }

            if (! empty($payment_params['pharmacy_order_id']) && empty($payment_params['payment_for'])) {
                $payment_params['payment_for'] = 'pharmacy';
            }

            if (! empty($payment_params['ecommerce_order_id']) && empty($payment_params['payment_for'])) {
                $payment_params['payment_for'] = 'ecommerce';
            }

            PaymentRequest::create($payment_params);

            $payment = PaymentRequest::where('id',$payment_id)->first();
        }

        return $payment;
    }


    protected function validatePayment($request)
    {
        $conditional_time = now()->subMinutes(30)->toDateTimeString();

        if(!isset($request['user_id']) || !$request['user_id']){
                return $this->throwCustomException('User not found');
        }

        $query = PaymentRequest::where('user_id',$request['user_id'])
                    ->where('created_at',">",$conditional_time)
                    ->where('status','P')
                    ->where('amount',$request['amount']);

        $payment_for = 'wallet';

        if(isset($request['plan_id']) && $request['plan_id']){
            $query = $query->where('plan_id',$request['plan_id']);
            $payment_for = 'subscription';
        }
        if(isset($request['request_id']) && $request['request_id']){
            $query = $query->where('request_id',$request['request_id']);
            $payment_for = null;
        }
        if(isset($request['food_order_id']) && $request['food_order_id']){
            $query = $query->where('food_order_id',$request['food_order_id']);
            $payment_for = null;
        }
        if(isset($request['courier_order_id']) && $request['courier_order_id']){
            $query = $query->where('courier_order_id',$request['courier_order_id']);
            $payment_for = null;
        }
        if(isset($request['grocery_order_id']) && $request['grocery_order_id']){
            $query = $query->where('grocery_order_id',$request['grocery_order_id']);
            $payment_for = null;
        }
        if(isset($request['pharmacy_order_id']) && $request['pharmacy_order_id']){
            $query = $query->where('pharmacy_order_id',$request['pharmacy_order_id']);
            $payment_for = null;
        }
        if(isset($request['ecommerce_order_id']) && $request['ecommerce_order_id']){
            $query = $query->where('ecommerce_order_id',$request['ecommerce_order_id']);
            $payment_for = null;
        }
        if($payment_for){
            $query = $query->where('payment_for',$request['payment_for']);
        }
        // dd($query->toSql(),$request['request_id']);

        return $query->first();
    }

    protected function getPayment($payment_id)
    {
        $payment = PaymentRequest::where('id',$payment_id)->first();
        return $payment;
    }

    /**
     * The ONLY safe way to settle a payment: the provider has confirmed it server-side.
     *
     * Runs under a row lock so concurrent callbacks (browser return + webhook) settle once, is
     * idempotent for an already-settled payment, and refuses under-payment, a currency mismatch or a
     * provider payment id that already settled another payment.
     *
     * @throws PaymentVerificationException
     */
    protected function settleVerifiedPayment($payment_id, VerifiedPayment $verified, $database)
    {
        return DB::transaction(function () use ($payment_id, $verified, $database) {
            $payment = PaymentRequest::where('id', $payment_id)->lockForUpdate()->first();

            if (!$payment) {
                throw new PaymentVerificationException('Payment not found');
            }

            if ($payment->status === 'S' || $payment->is_paid) {
                return $payment; // already settled: callbacks are idempotent
            }

            if ($payment->status === 'F') {
                throw new PaymentVerificationException('Payment was marked failed');
            }

            if ($verified->amount + 0.009 < (float) $payment->amount) {
                Log::warning('payment_verification_amount_mismatch', [
                    'payment' => $payment->id, 'gateway' => $verified->gateway,
                    'expected' => $payment->amount, 'paid' => $verified->amount,
                ]);
                throw new PaymentVerificationException('Paid amount is lower than the amount due');
            }

            if ($verified->currency && $payment->currency
                && strcasecmp($verified->currency, $payment->currency) !== 0
                && env('APP_FOR') !== 'demo') {
                Log::warning('payment_verification_currency_mismatch', [
                    'payment' => $payment->id, 'gateway' => $verified->gateway,
                    'expected' => $payment->currency, 'paid' => $verified->currency,
                ]);
                throw new PaymentVerificationException('Paid currency does not match');
            }

            $reused = PaymentRequest::where('gateway', $verified->gateway)
                ->where('gateway_reference', $verified->reference)
                ->where('id', '!=', $payment->id)
                ->exists();
            if ($reused) {
                Log::warning('payment_verification_reference_reused', [
                    'payment' => $payment->id, 'gateway' => $verified->gateway, 'reference' => $verified->reference,
                ]);
                throw new PaymentVerificationException('This provider payment was already used');
            }

            $payment->forceFill([
                'gateway' => $verified->gateway,
                'gateway_reference' => $verified->reference,
                'amount_paid' => $verified->amount,
                'currency_paid' => $verified->currency,
                'verified_at' => now(),
            ])->save();

            return $this->makePayment($payment->id, $database);
        });
    }

    protected function makePayment($payment_id,$database)
    {
        PaymentRequest::where('id',$payment_id)->update(['is_paid'=>true,'status'=>'S']);
        $payment = $this->getPayment($payment_id);

        if ($payment->payment_for === 'food' && ! empty($payment->food_order_id)
            && class_exists(\Modules\FoodDelivery\Services\FoodPaymentSettlementService::class)) {
            return app(\Modules\FoodDelivery\Services\FoodPaymentSettlementService::class)->settle($payment, $database);
        }

        if ($payment->payment_for === 'courier' && ! empty($payment->courier_order_id)
            && class_exists(\Modules\Courier\Services\CourierPaymentSettlementService::class)) {
            return app(\Modules\Courier\Services\CourierPaymentSettlementService::class)->settle($payment, $database);
        }

        if ($payment->payment_for === 'grocery' && ! empty($payment->grocery_order_id)
            && class_exists(\Modules\Grocery\Services\GroceryPaymentSettlementService::class)) {
            return app(\Modules\Grocery\Services\GroceryPaymentSettlementService::class)->settle($payment, $database);
        }

        if ($payment->payment_for === 'pharmacy' && ! empty($payment->pharmacy_order_id)
            && class_exists(\Modules\Pharmacy\Services\PharmacyPaymentSettlementService::class)) {
            return app(\Modules\Pharmacy\Services\PharmacyPaymentSettlementService::class)->settle($payment, $database);
        }

        if ($payment->payment_for === 'ecommerce' && ! empty($payment->ecommerce_order_id)
            && class_exists(\Modules\Ecommerce\Services\EcommercePaymentSettlementService::class)) {
            return app(\Modules\Ecommerce\Services\EcommercePaymentSettlementService::class)->settle($payment, $database);
        }

        $amount = ($payment->amount);
        $payment_for = $payment->payment_for;
        $user_id = $payment->user_id;
        $request_id = $payment->request_id;
        $plan_id = $payment->plan_id;

//Handle the sucess payment  Here
           if ($payment_for=="wallet") {

                $request_id = null;

                $user = User::find($user_id);

                if ($user->hasRole('user')) {
                    $wallet_model = new UserWallet();
                    $wallet_add_history_model = new UserWalletHistory();
                    $user_id = $user->id;
                } elseif($user->hasRole('driver')) {
                            $wallet_model = new DriverWallet();
                            $wallet_add_history_model = new DriverWalletHistory();
                            $user_id = $user->driver->id;
                }else {
                            $wallet_model = new OwnerWallet();
                            $wallet_add_history_model = new OwnerWalletHistory();
                            $user_id = $user->owner->id;
                }

                $user_wallet = $wallet_model::firstOrCreate([
                    'user_id'=>$user_id]);
                $user_wallet->amount_added += $amount;
                $user_wallet->amount_balance += $amount;
                $user_wallet->save();
                $user_wallet->fresh();

                $wallet_add_history_model::create([
                    'user_id'=>$user_id,
                    'amount'=>$amount,
                    'transaction_id'=>$payment_id,
                    'remarks'=>WalletRemarks::MONEY_DEPOSITED_TO_E_WALLET,
                    'is_credit'=>true]);


                // $title = custom_trans('amount_credited_to_your_wallet_title');
                // $body = custom_trans('amount_credited_to_your_wallet_body');

                // dispatch(new SendPushNotification($user,$title,$body));

                $notification = DB::table('notification_channels')
                        ->where('topics', 'User Wallet Amount') // Match the correct topic
                        ->first();

            //    send push notification 
                if ($notification && $notification->push_notification == 1) {
                        // Determine the user's language or default to 'en'
                    $userLang = $user->lang ?? 'en';
                    // dd($userLang);
    
                    // Fetch the translation based on user language or fall back to 'en'
                    $translation = DB::table('notification_channels_translations')
                        ->where('notification_channel_id', $notification->id)
                        ->where('locale', $userLang)
                        ->first();
    
                    // If no translation exists, fetch the default language (English)
                    if (!$translation) {
                        $translation = DB::table('notification_channels_translations')
                            ->where('notification_channel_id', $notification->id)
                            ->where('locale', 'en')
                            ->first();
                    }            
                    
                    $title =  $translation->push_title ?? $notification->push_title;
                    $body = strip_tags($translation->push_body ?? $notification->push_body);
                    dispatch(new SendPushNotification($user, $title, $body));
                }



            } elseif ($payment_for == 'subscription') {
                $plan = Subscription::find($plan_id);

                $user = User::find($user_id);
                $driver_wallet = $user->driver->DriverWallet;
                $driver_wallet->amount_spent += $amount;
                $driver_wallet->save();

                $user->driver->driverWalletHistory()->create([
                    'amount'=>$amount,
                    'transaction_id'=>$payment_id,
                    'remarks'=>WalletRemarks::SUBSCRIPTION_FEE,
                    'is_credit'=>false,
                ]);

                $driver = $user->driver;

                $expire_at = Carbon::parse(now())->addDay($plan->subscription_duration)->toDateTimeString();
                 $params = [
                    'driver_id' => $driver->id,
                    'subscription_id' => $plan_id,
                    'amount' => $amount,
                    'payment_opt' => 0,
                    'expired_at' => $expire_at,
                ];
                $params['transaction_id'] = $payment_id;
                $params['subscription_type'] = 1;
                $subscription = SubscriptionDetail::create($params);
                $driver->update([
                    'is_subscribed' => true,
                    'subscription_detail_id' => $subscription->id,
                ]);

                // $title = custom_trans('subscription_title', [], $user->lang);
                // $body = custom_trans('subscription_body', [], $user->lang);
                

                // dispatch(new SendPushNotification($user,$title,$body));

                $notification = DB::table('notification_channels')
                            ->where('topics', 'Driver Subscription') // Match the correct topic
                            ->first();

            //    send push notification 
                if ($notification && $notification->push_notification == 1) {
                        // Determine the user's language or default to 'en'
                    $userLang = $user->lang ?? 'en';
                    // dd($userLang);
    
                    // Fetch the translation based on user language or fall back to 'en'
                    $translation = DB::table('notification_channels_translations')
                        ->where('notification_channel_id', $notification->id)
                        ->where('locale', $userLang)
                        ->first();
    
                    // If no translation exists, fetch the default language (English)
                    if (!$translation) {
                        $translation = DB::table('notification_channels_translations')
                            ->where('notification_channel_id', $notification->id)
                            ->where('locale', 'en')
                            ->first();
                    }            
                    
                    $title =  $translation->push_title ?? $notification->push_title;
                    $body = strip_tags($translation->push_body ?? $notification->push_body);
                    dispatch(new SendPushNotification($user, $title, $body));
                }
            }else{


                $request_detail = RequestModel::where('id', $request_id)->first();

                
                $web_booking_value = $request_detail->web_booking ?? 0;

              
                $request_detail->update(['is_paid' => true]);

                // Food trips: driver share is credited by FoodDriverEarningsService on settlement.
                // Do not also credit taxi TRIP_COMMISSION here (would double-pay the driver).
                if (($request_detail->transport_type ?? null) === 'food' || ! empty($request_detail->food_order_id)) {
                    return $payment;
                }

                $driver_commision = $request_detail->requestBill->driver_commision;
                if($request_detail->driverDetail->owner()->exists())
                {
                    $wallet_model = new OwnerWallet();
                    $wallet_add_history_model = new OwnerWalletHistory();
                    $user_id = $request_detail->driverDetail->owner_id;
                }else{
                    $wallet_model = new DriverWallet();
                    $wallet_add_history_model = new DriverWalletHistory();
                    $user_id = $request_detail->driver_id;
                }
                /*wallet Modal*/
                $user_wallet = $wallet_model::firstOrCreate([
                'user_id'=>$user_id]);
                $user_wallet->amount_added += $driver_commision;
                $user_wallet->amount_balance += $driver_commision;
                $user_wallet->save();
                $user_wallet->fresh();
                /*wallet history*/
                $wallet_add_history_model::create([
                'user_id'=>$user_id,
                'amount'=>$driver_commision,
                'transaction_id'=>$payment_id,
                'remarks'=>WalletRemarks::TRIP_COMMISSION_FOR_DRIVER,
                'is_credit'=>true]);

                $additional_charges_amount = $request_detail->requestBill->additional_charges_amount;

                if($additional_charges_amount > 0){


                    if($request_detail->driverDetail->owner()->exists())
                    {
                        $owner_wallet = $request_detail->driverDetail->owner->ownerWalletDetail;
                        $owner_wallet->amount_added += $additional_charges_amount;
                        $owner_wallet->amount_balance += $additional_charges_amount;
                        $owner_wallet->save();
            
                        $owner_wallet_history = $request_detail->driverDetail->owner->ownerWalletHistoryDetail()->create([
                            'amount'=>$additional_charges_amount,
                            'transaction_id'=>$payment_id,
                            'remarks'=>WalletRemarks::ADDITIONAL_CHARGE_AMOUNT,
                            'is_credit'=>true
                        ]);
                    }else{
                        $driver_wallet = $request_detail->driverDetail->driverWallet;
                        $driver_wallet->amount_added += $additional_charges_amount;
                        $driver_wallet->amount_balance += $additional_charges_amount;
                        $driver_wallet->save();
            
                        $driver_wallet_history = $request_detail->driverDetail->driverWalletHistory()->create([
                            'amount'=>$additional_charges_amount,
                            'transaction_id'=>$payment_id,
                            'remarks'=>WalletRemarks::ADDITIONAL_CHARGE_AMOUNT,
                            'is_credit'=>true
                        ]);
                    }
                }

                $notification = DB::table('notification_channels')
                    ->where('topics', 'User Wallet Amount') // Match the correct topic
                    ->first();

            //    send push notification 
                if ($notification && $notification->push_notification == 1) {
                        // Determine the user's language or default to 'en'
                    $userLang = $request_detail->driverDetail->user->lang ?? 'en';
                    // dd($userLang);
    
                    // Fetch the translation based on user language or fall back to 'en'
                    $translation = DB::table('notification_channels_translations')
                        ->where('notification_channel_id', $notification->id)
                        ->where('locale', $userLang)
                        ->first();
    
                    // If no translation exists, fetch the default language (English)
                    if (!$translation) {
                        $translation = DB::table('notification_channels_translations')
                            ->where('notification_channel_id', $notification->id)
                            ->where('locale', 'en')
                            ->first();
                    }            
                    
                    $title =  $translation->push_title ?? $notification->push_title;
                    $body = strip_tags($translation->push_body ?? $notification->push_body);
                    dispatch(new SendPushNotification($request_detail->driverDetail->user, $title, $body));
                }


// 
                if ($request_detail->promo_id){
                    $discount = $request_detail->requestBill->promo_discount;
                    if($discount>0) {
                        if($request_detail->driverDetail->owner()->exists())
                        {
                            $owner_wallet = $request_detail->driverDetail->owner->ownerWalletDetail;
                            $owner_wallet->amount_added += $discount;
                            $owner_wallet->amount_balance += $discount;
                            $owner_wallet->save();
                
                            $owner_wallet_history = $request_detail->driverDetail->owner->ownerWalletHistoryDetail()->create([
                                'amount'=>$discount,
                                'transaction_id'=>$payment_id,
                                'remarks'=>WalletRemarks::DISCOUNTED_AMOUNT,
                                'is_credit'=>true
                            ]);
                        }else{
                            $driver_wallet = $request_detail->driverDetail->driverWallet;
                            $driver_wallet->amount_added += $discount;
                            $driver_wallet->amount_balance += $discount;
                            $driver_wallet->save();
                
                            $driver_wallet_history = $request_detail->driverDetail->driverWalletHistory()->create([
                                'amount'=>$discount,
                                'transaction_id'=>$payment_id,
                                'remarks'=>WalletRemarks::DISCOUNTED_AMOUNT,
                                'is_credit'=>true
                            ]);
                        }
                    }
                }     

                $database->getReference('requests/'.$request_detail->id)->update(['is_paid'=>1]);

            }

        return $payment;
    }
    
}
