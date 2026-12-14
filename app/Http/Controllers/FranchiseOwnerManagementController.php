<?php

namespace App\Http\Controllers;
use Inertia\Inertia;
use App\Base\Libraries\QueryFilter\QueryFilterContract;
use App\Models\Admin\FranchiseOwnerNeededDocument;
use Illuminate\Http\Request;
use App\Models\Country;
use App\Models\Conversation;
use App\Transformers\CountryTransformer;
use App\Base\Constants\Masters\WalletRemarks;
use App\Models\Method;
use App\Models\Payment\WalletWithdrawalRequest;
use App\Transformers\Payment\WalletWithdrawalRequestsTransformer;
use App\Transformers\Transformer\FranchiseWalletTransformer;
use App\Transformers\Payment\FranchiseWalletHistoryTransformer;
use App\Models\Payment\FranchiseBankInfo;
use App\Models\Payment\FranchiseWallet;
use App\Models\Payment\FranchiseWalletHistory;
use App\Models\Admin\AdminDetail;
use App\Models\Admin\Franchise;
use App\Jobs\Mails\SendDriverWithdrawalAcceptMailNotification;
use App\Jobs\Mails\SendDriverWithdrawalDeclineMailNotification;
use App\Jobs\Notifications\SendPushNotification;
use App\Base\Constants\Masters\PaymentType;
use App\Base\Constants\Auth\Role;
use App\Transformers\BankInfoTransformer;
use App\Base\Filters\Admin\ServiceLocationFilter;
use App\Models\Admin\ServiceLocation;


class FranchiseOwnerManagementController extends Controller
{
    public function ownerNeededDocumentIndex() {
        return Inertia::render('pages/franchise_owner_needed_documents/index');
    }

    public function ownerNeededDocumentList(QueryFilterContract $queryFilter,) {
        $query = FranchiseOwnerNeededDocument::query();
        $results = $queryFilter->builder($query)->paginate();
        return response()->json([
            'results' => $results->items(),
            'paginator' => $results,
        ]);
    }

    public function ownerNeededDocumentCreate() 
    {
        return Inertia::render('pages/franchise_owner_needed_documents/create');
    }

    public function ownerNeededDocumentStore(Request $request) 
    {
        if(env('APP_FOR') == 'demo') {
            return response()->json([
                'alertMessage' => 'You are not Authorized',
            ],403);
        }
        // dd($request->all());
        $validated = $request->validate([
            'name' => 'required',
            'has_identify_number' => 'required',
            'has_expiry_date' => 'required',
        ]);
        if($request->has_identify_number){
            $validated['identify_number_locale_key'] = $request->identify_number_locale_key;
        }

        $validated['active'] = true;
        $validated['image_type'] = $request->image_type;
        $validated['document_name_front'] = $request->document_name_front;
        $validated['document_name_back'] = $request->document_name_back;

        $validated['is_editable'] = $request->is_editable;
        $validated['is_required'] = $request->is_required;

        $document = FranchiseOwnerNeededDocument::create($validated);
        return response()->json([
            'successMessage' => 'Document created successfully.',
            'result' => $document,
        ],201);

    }
    public function ownerNeededDocumentEdit(FranchiseOwnerNeededDocument $document,Request $request) 
    {
        return Inertia::render('pages/franchise_owner_needed_documents/create',['document'=>$document]);
    }
    public function ownerNeededDocumentUpdate(FranchiseOwnerNeededDocument $document,Request $request) 
    {
        if(env('APP_FOR') == 'demo') {
            return response()->json([
                'alertMessage' => 'You are not Authorized',
            ],403);
        }
        // dd($request->all());
        $validated = $request->validate([
            'name' => 'required',
            'has_identify_number' => 'required',
            'has_expiry_date' => 'required',
        ]);
        $validated['image_type'] = $request->image_type;
        $validated['document_name_front'] = $request->document_name_front;
        $validated['document_name_back'] = $request->document_name_back;

        $validated['is_editable'] = $request->is_editable;
        $validated['is_required'] = $request->is_required;

        if($request->has_identify_number){
            $validated['identify_number_locale_key'] = $request->identify_number_locale_key;
        }
        $document->update($validated);
        return response()->json([
            'successMessage' => 'Document Updated successfully.',
            'result' => $document,
        ],201);
    }
    public function ownerNeededDocumentToggle(Request $request) {
        if(env('APP_FOR') == 'demo') {
            return response()->json([
                'alertMessage' => 'You are not Authorized',
            ],403);
        }
        FranchiseOwnerNeededDocument::where('id',$request->id)->update(['active'=>$request->status]);
        return response()->json([
            'successMessage' => 'Document Status updated successfully.',
        ],201);
    }
    public function ownerNeededDocumentDelete(FranchiseOwnerNeededDocument $document) {
        if(env('APP_FOR') == 'demo') {
            return response()->json([
                'alertMessage' => 'You are not Authorized',
            ],403);
        }
        // dd($document);
        $document->delete();
        return response()->json([
            'successMessage' => 'Document Deleted successfully.',
        ],201);
    }



    public function withdrawalRequest (){
        return Inertia::render('franchise/withdrawal_request/index');    
    }

     public function withdrawalRequestList (QueryFilterContract $queryFilter){
        
        $user = auth()->user()->franchise;

        $query = WalletWithdrawalRequest::where('franchise_id', $user->id);

        $results = $queryFilter->builder($query)->customFilter(new ServiceLocationFilter)->paginate();

        return response()->json([
            'results' => $results->items(),
            'paginator' => $results,
        ]);
    }

    public function listBankInfo()
    {
        $methods  = Method::where('active', true)->get();
        
      $result =  fractal($methods, new BankInfoTransformer);
      
      return $this->respondSuccess($result);
      
    }

    public function updateBankinfoNewWeb(Request $request)
    {

        if (auth()->user()->hasRole(Role::FRANCHISE_OWNER)) 
        {
        // Validate Request id
            $request->validate([
            'method_id' => 'required|exists:methods,id',
            ]);


            $method_detail = Method::where('id',$request->method_id)->first();

            $franchiseId = auth()->user()->franchise->id;

            $request_params = $request->all();

            foreach ($request_params as $key => $request_param) {
                    
                $field_data = $method_detail->fields()->where('input_field_name',$key)->first();

                if($field_data){

                    $franchiseBankInfo = FranchiseBankInfo::where('franchise_id', $franchiseId)
                    ->where('method_id', $request->method_id)
                    ->where('field_id', $field_data->id)
                    ->first();

                if(!$franchiseBankInfo){

                    FranchiseBankInfo::create([
                        'franchise_id' => $franchiseId,
                        'method_id' => $request->method_id,
                        'field_id' => $field_data->id,
                        'value' => $request->$key,
                    ]);


                }else{

                    $franchiseBankInfo->update([
                        'value' => $request->$key,
                    ]);
                }

                }

                    
            }
            return $this->respondSuccess(['message' => 'Franchise Bank information updated successfully.']);          

        }
    }

    public function requestForWithdrawalWeb(Request $request)
    {

        $created_params = $request->all();
        $created_params['payment_status'] = "requested";

        if (access()->hasRole(Role::FRANCHISE_OWNER)) {

            $user_info = auth()->user()->franchise;
            $currency_code = auth()->user()->countryDetail->currency_code;
            $currency_symbol = auth()->user()->countryDetail->currency_symbol;
 
            $created_params['requested_currency'] = $currency_code;
            $created_params['franchise_id'] = auth()->user()->franchise->id;
            // dd( $created_params);
            $franchise_wallet = auth()->user()->franchise->franchiseWallet;
            // dd($franchise_wallet);
            $wallet_balance = $franchise_wallet->amount_balance;
            $bank_info_exists = false;

            if (auth()->user()->franchise->bankInfo()->exists()) {

                $bank_info_exists = true;
            }
            else{
                $this->throwCustomException('Update Your bank Details');
            }

            if ($wallet_balance <= 0) {

                $this->throwCustomException('Your wallet balance is too low');

            }

            if ($wallet_balance < $request->requested_amount) {

                $this->throwCustomException('Yout wallet balance is too low than your requested amount');

            }

            $exists_request = WalletWithdrawalRequest::where('franchise_id', $user_info->id)->where('status', 0)->exists();

            if ($exists_request == true) {
                $this->throwCustomException('You cannot make multiple request. please wait for your existing request approval');
            }

        } 


        WalletWithdrawalRequest::create($created_params);

        return $this->respondSuccess(null, 'wallet_withdrawal_requested');


    }

    public function walletHistoryWeb()
    {
        if (access()->hasRole(Role::FRANCHISE_OWNER)) {
            $query = FranchiseWalletHistory::where('user_id', auth()->user()->franchise->id)->orderBy('created_at', 'desc');
            $result = filter($query, new FranchiseWalletHistoryTransformer)->defaultSort('created_at')->paginate();
            

            $franchise_wallet = auth()->user()->franchise->franchiseWallet;
          
            // dd($franchise_wallet);
            if (!$franchise_wallet) {

                $wallet_balance = 0;

            } else {                
                $wallet_balance = $franchise_wallet->amount_balance;

            }
            // dd(auth()->user());
            // dd( $wallet_balance);

            $currency_code = auth()->user()->countryDetail->currency_code;
            $currency_symbol = auth()->user()->countryDetail->currency_symbol;
        } 

        $methods = Method::with('fields')->get(); // Fetch all methods with their fields
       $bankInfos = auth()->user()->franchise?->bankInfo ?? collect();

$formattedBankInfos = $methods->map(function ($method) use ($bankInfos) {

    $fields = $method->fields->map(function ($field) use ($bankInfos) {
        $info = $bankInfos->firstWhere('field_id', $field->id);

        return !empty($info?->value)
            ? [
                'field_name' => $field->input_field_name,
                'value'      => $info->value,
            ]
            : null;
    })->filter()->values(); // remove empty fields

    // Remove method if no fields have value
    if ($fields->isEmpty()) {
        return null;
    }

    return [
        'method_name' => $method->method_name,
        'fields'      => $fields,
    ];

})->filter()->values(); // 

        return response()->json(['success' => true,
            'message' => 'wallet_history_listed',
            'wallet_balance' => $wallet_balance,
            'currency_code' => $currency_code,
            'currency_symbol' => $currency_symbol,
            'wallet_history' => $result,
            'bank_info_exists' => $formattedBankInfos,
        ]);
    }

    
}
