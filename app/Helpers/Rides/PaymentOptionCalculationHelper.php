<?php

namespace App\Helpers\Rides;

use Illuminate\Support\Facades\Log;
use App\Base\Constants\Masters\PaymentType;
use App\Base\Constants\Masters\WalletRemarks;
use App\Models\Payment\AgentWallet;
use App\Models\Admin\Agents;
use App\Models\Payment\FranchiseWallet;
use App\Models\Admin\Franchise;

trait PaymentOptionCalculationHelper
{



    /**
     * Calculate and charge Ride fare
     * @param Request $request_detail with generated bill
     * 
     */
    //
    protected function handlePayment($request_detail)
    {
        // Food delivery: customer payment is settled at food checkout;
        // driver earnings are credited by FoodDriverEarningsService / COD ledger.
        // Running taxi wallet/cash settlement here double-charges the customer
        // and double-credits the driver.
        if (($request_detail->transport_type ?? null) === 'food' || ! empty($request_detail->food_order_id)) {
            return true;
        }

        if ($request_detail->payment_opt==PaymentType::CARD) {
            if(!$request_detail->is_parcel)
            {
                if($request_detail->requestBill->agent_commision > 0){
                    $agent_commission = $this->agentCommission($request_detail);
                }if($request_detail->requestBill->franchise_owner_commision > 0){
                    $franchise_owner_commision = $this->franchiseOwnerCommission($request_detail);
                }
                if($request_detail->requestBill->franchise_owner_commision > 0){
                    $franchise_owner_commision = $this->franchiseOwnerCommission($request_detail);
                }
                return true;
            }
        }
        $bill_detail = $request_detail->requestBill;
        
        if ($request_detail->payment_opt==PaymentType::WALLET) {
            $chargable_amount = $bill_detail->total_amount;
            $user_wallet = $request_detail->userDetail->userWallet;

            if ($chargable_amount<=$user_wallet->amount_balance) {
                $user_wallet->amount_balance -= $chargable_amount;
                $user_wallet->amount_spent += $chargable_amount;
                $user_wallet->save();

                $user_wallet_history = $request_detail->userDetail->userWalletHistory()->create([
                'amount'=>$chargable_amount,
                'transaction_id'=>str_random(6),
                'request_id'=>$request_detail->id,
                'remarks'=>WalletRemarks::SPENT_FOR_TRIP_REQUEST,
                'is_credit'=>false]);
            }else{
                return false;
            }
        }

        
        if ($request_detail->payment_opt==PaymentType::CASH){

            $total_admin_commission = $bill_detail->admin_commision_with_tax;

            if($request_detail->driverDetail->owner()->exists())
            {
                $owner_wallet = $request_detail->driverDetail->owner->ownerWalletDetail;
                $owner_wallet->amount_spent += $total_admin_commission;
                $owner_wallet->amount_balance -= $total_admin_commission;
                $owner_wallet->save();
    
                $owner_wallet_history = $request_detail->driverDetail->owner->ownerWalletHistoryDetail()->create([
                    'amount'=>$total_admin_commission,
                    'transaction_id'=>str_random(6),
                    'remarks'=>WalletRemarks::ADMIN_COMMISSION_FOR_REQUEST,
                    'is_credit'=>false
                ]);
            }else{
                $driver_wallet = $request_detail->driverDetail->driverWallet;
                $driver_wallet->amount_spent += $total_admin_commission;
                $driver_wallet->amount_balance -= $total_admin_commission;
                $driver_wallet->save();
    
                $driver_wallet_history = $request_detail->driverDetail->driverWalletHistory()->create([
                    'amount'=>$total_admin_commission,
                    'transaction_id'=>str_random(6),
                    'remarks'=>WalletRemarks::ADMIN_COMMISSION_FOR_REQUEST,
                    'is_credit'=>false
                ]);
            }

            if ($request_detail->promo_id){
                $discount = $bill_detail->promo_discount;

                if($request_detail->driverDetail->owner()->exists())
                {
                    $owner_wallet = $request_detail->driverDetail->owner->ownerWalletDetail;
                    $owner_wallet->amount_added += $discount;
                    $owner_wallet->amount_balance += $discount;
                    $owner_wallet->save();
        
                    $owner_wallet_history = $request_detail->driverDetail->owner->ownerWalletHistoryDetail()->create([
                        'amount'=>$discount,
                        'transaction_id'=>str_random(6),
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
                        'transaction_id'=>str_random(6),
                        'remarks'=>WalletRemarks::DISCOUNTED_AMOUNT,
                        'is_credit'=>true
                    ]);
                }
            }
        }else{

            $driver_commision = $bill_detail->driver_commision;

            if($request_detail->driverDetail->owner()->exists())
            {
                $owner_wallet = $request_detail->driverDetail->owner->ownerWalletDetail;
                $owner_wallet->amount_added += $driver_commision;
                $owner_wallet->amount_balance += $driver_commision;
                $owner_wallet->save();
    
                $owner_wallet_history = $request_detail->driverDetail->owner->ownerWalletHistoryDetail()->create([
                    'amount'=>$driver_commision,
                    'transaction_id'=>str_random(6),
                    'remarks'=>WalletRemarks::TRIP_COMMISSION_FOR_DRIVER,
                    'is_credit'=>true
                ]);
            }else{
                $driver_wallet = $request_detail->driverDetail->driverWallet;
                $driver_wallet->amount_added += $driver_commision;
                $driver_wallet->amount_balance += $driver_commision;
                $driver_wallet->save();
    
                $driver_wallet_history = $request_detail->driverDetail->driverWalletHistory()->create([
                    'amount'=>$driver_commision,
                    'transaction_id'=>str_random(6),
                    'remarks'=>WalletRemarks::TRIP_COMMISSION_FOR_DRIVER,
                    'is_credit'=>true
                ]);
            }
            $additional_charges_amount = $request_detail->requestBill->additional_charges_amount;

            if($additional_charges_amount>0){


                if($request_detail->driverDetail->owner()->exists())
                {
                    $owner_wallet = $request_detail->driverDetail->owner->ownerWalletDetail;
                    $owner_wallet->amount_added += $additional_charges_amount;
                    $owner_wallet->amount_balance += $additional_charges_amount;
                    $owner_wallet->save();
        
                    $owner_wallet_history = $request_detail->driverDetail->owner->ownerWalletHistoryDetail()->create([
                        'amount'=>$additional_charges_amount,
                        'transaction_id'=>str_random(6),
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
                        'transaction_id'=>str_random(6),
                        'remarks'=>WalletRemarks::ADDITIONAL_CHARGE_AMOUNT,
                        'is_credit'=>true
                    ]);
                }
            }

        }        
        if($request_detail->requestBill->agent_commision > 0){
            $agent_commission = $this->agentCommission($request_detail);
        }
        if($request_detail->requestBill->franchise_owner_commision > 0){
            $franchise_owner_commision = $this->franchiseOwnerCommission($request_detail);
        }
        return true;
    }


     /**
     * agent commission
     * @return
     */
    protected function agentCommission($request_detail)
    {
        if( get_settings('dispatcher-addons') == 1){
            if($request_detail->requestBill->agent_commision > 0){
                $agent = Agents::where('user_id', $request_detail->booked_by)->first();
                $agent_wallet = AgentWallet::where('user_id', $agent->id)->first();
                
                $agent_wallet->amount_added += $request_detail->requestBill->agent_commision;
                $agent_wallet->amount_balance += $request_detail->requestBill->agent_commision;
                $agent_wallet->save();

                // Add the history
                $agent->agentWalletHistory()->create([
                    'amount'=>$request_detail->requestBill->agent_commision,
                    'transaction_id'=>str_random(6),
                    'remarks' => WalletRemarks::AGENT_COMMISSION_FOR_REQUEST,
                    'is_credit'=>true,
                ]);
                return  $agent;
            }
        }
    }
     protected function franchiseOwnerCommission($request_detail)
    {
        if( get_settings('franchise-addons') == 1){
            if($request_detail->requestBill->franchise_owner_commision > 0){
                $franchise = Franchise::where('zone_id', $request_detail->zoneType->zone_id)->where('approve', 1)->first();
                if($franchise){
                    $franchise_wallet = FranchiseWallet::where('user_id', $franchise->id)->first();
                
                    $franchise_wallet->amount_added += $request_detail->requestBill->franchise_owner_commision;
                    $franchise_wallet->amount_balance += $request_detail->requestBill->franchise_owner_commision;
                    $franchise_wallet->save();

                    // Add the history
                    $franchise->franchiseWalletHistory()->create([
                        'amount'=>$request_detail->requestBill->franchise_owner_commision,
                        'transaction_id'=>str_random(6),
                        'remarks' => WalletRemarks::FRANCHISE_COMMISSION_FOR_REQUEST,
                        'is_credit'=>true,
                    ]);
                    return  $franchise;
                }
            
            }
        }
    }

    
}
