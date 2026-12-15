<?php

namespace App\Http\Controllers;

use App\Base\Filters\Master\CommonMasterFilter;
use App\Base\Libraries\QueryFilter\QueryFilterContract;
use App\Http\Controllers\Web\BaseController;
use Illuminate\Http\Request;
use App\Models\Admin\SingleLandingPage;
use App\Models\Admin\LandingHeader;
use Illuminate\Support\Facades\Validator;
use App\Base\Services\ImageUploader\ImageUploaderContract;
use DB;
use Auth;
use Session;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use App\Base\Services\ImageUploader\ImageUploader;
use Illuminate\Support\Str;
use App\Models\Admin\Setting;
use Illuminate\Support\Facades\Mail;
use App\Mail\Mailer\LandingContactEmail;
use App\Models\Admin\LandingEmail;
use Illuminate\Support\Facades\Http;
use App\Models\Languages;
use App\Models\Admin\SingleLandingHeader;
use App\Models\ThirdPartySetting;


class SingleLandingPageController extends BaseController
{
    protected $imageUploader;

    protected $singlelandingpage;

 

    public function __construct(SingleLandingPage $singlelandingpage, ImageUploaderContract $imageUploader)
    {
        $this->singlelandingpage = $singlelandingpage;
        $this->imageUploader = $imageUploader;
    }

    public function index()
    {
        return Inertia::render('pages/singlelandingpage/index');
    }


    // List of Vehicle Type
    public function list(QueryFilterContract $queryFilter, Request $request)
    {
        $query = SingleLandingPage::query();
//  dd($query);
        $results = $queryFilter->builder($query)->paginate();
// dd($results);
        return response()->json([
            'results' => $results->items(),
            'paginator' => $results,
        ]);
    }
    public function create()
    {
        
        $settings = ThirdPartySetting::where('module', 'ai-setup')->pluck('value', 'name')->toArray();

        return Inertia::render('pages/singlelandingpage/create',['app_for'=>env('APP_FOR'),'settings'=>$settings['enable_open_ai_setup']]);
    }
    public function store(Request $request)
    {
         
        // Validate the incoming request
        $request->validate([
            'hero_para' => 'required',
            'hero_img_1' => 'required',
            'hero_img_2' => 'required',
            'hero_img_3' => 'required',
            'hero_img_4' => 'required',
            'hero_img_5' => 'required', 
            'adv_title' => 'required',
            'adv_para' => 'required',            
            'adv_box1_title' => 'required',
            'adv_box1_para' => 'required', 
            'adv_box1_img' => 'required', 
            'adv_box2_title' => 'required',
            'adv_box2_para' => 'required',
            'adv_box2_img' => 'required',
            'adv_box3_title' => 'required',
            'adv_box3_para' => 'required',
            'adv_box3_img' => 'required',
            'adv_box4_title' => 'required',
            'adv_box4_para' => 'required',
            'adv_box4_img'=>'required',
            'adv_box5_title' => 'required',
            'adv_box5_para' => 'required',
            'adv_box5_img' => 'required',
            'adv_box5_para' => 'required',
            'locale' => 'required',
            'language' => 'required',
        ]);

        $created_params = $request->all();   

        // dd($created_params);
        // Handle single image uploads
        if ($uploadedFile = $request->file('hero_img_1')) {
            $created_params['hero_img_1'] = $this->imageUploader->file($uploadedFile)
                ->saveSingleLandingPage();
        }
        if ($uploadedFile = $request->file('hero_img_2')) {
            $created_params['hero_img_2'] = $this->imageUploader->file($uploadedFile)
                ->saveSingleLandingPage();
        }
        if ($uploadedFile = $request->file('hero_img_3')) {
            $created_params['hero_img_3'] = $this->imageUploader->file($uploadedFile)
                ->saveSingleLandingPage();
        }
        if ($uploadedFile = $request->file('hero_img_4')) {
            $created_params['hero_img_4'] = $this->imageUploader->file($uploadedFile)
                ->saveSingleLandingPage();
        }
        if ($uploadedFile = $request->file('hero_img_5')) {
            $created_params['hero_img_5'] = $this->imageUploader->file($uploadedFile)
                ->saveSingleLandingPage();
        }
       if ($request->hasFile('adv_box1_img')) {
            foreach ($request->file('adv_box1_img') as $file) {
                $created_params['adv_box1_img']  = $this->imageUploader->file($file)->saveSingleLandingPage();
            }
        }
       if ($request->hasFile('adv_box2_img')) {
            foreach ($request->file('adv_box2_img') as $file) {
                $created_params['adv_box2_img']  = $this->imageUploader->file($file)->saveSingleLandingPage();
            }
        }
         if ($request->hasFile('adv_box3_img')) {
            foreach ($request->file('adv_box3_img') as $file) {
                $created_params['adv_box3_img']  = $this->imageUploader->file($file)->saveSingleLandingPage();
            }
        }
         if ($request->hasFile('adv_box4_img')) {
            foreach ($request->file('adv_box4_img') as $file) {
                $created_params['adv_box4_img']  = $this->imageUploader->file($file)->saveSingleLandingPage();
            }
        }
          if ($request->hasFile('adv_box5_img')) {
            foreach ($request->file('adv_box5_img') as $file) {
                $created_params['adv_box5_img']  = $this->imageUploader->file($file)->saveSingleLandingPage();
            }
        }
       
        if ($request->hasFile('contact_img')) {
            foreach ($request->file('contact_img') as $file) {
                $created_params['contact_img']  = $this->imageUploader->file($file)->saveSingleLandingPage();
            }
        }
   
        SingleLandingPage::create($created_params);
    // dd($created_params);
    
        // Optionally, return a response
        return response()->json([
            'successMessage' => 'Landing Page created successfully.'
        ], 201);
    }

    public function edit($id)
    {
        
        
        $settings = ThirdPartySetting::where('module', 'ai-setup')->pluck('value', 'name')->toArray();
        $singlelandingpage = SingleLandingPage::find($id);
        // dd($landingAbouts);
        return Inertia::render(
            'pages/singlelandingpage/create',
            ['singlelandingpage' => $singlelandingpage,'app_for'=>env('APP_FOR'),'settings'=>$settings['enable_open_ai_setup']]
        );
    }
    public function update(Request $request, SingleLandingPage $singlelandingpage)
    {     
         // Validate the incoming request
        $request->validate([
           'hero_para' => 'required',
            'hero_img_1' => 'required',
            'hero_img_2' => 'required',
            'hero_img_3' => 'required',
            'hero_img_4' => 'required',
            'hero_img_5' => 'required', 
            'adv_title' => 'required',
            'adv_para' => 'required',            
            'adv_box1_title' => 'required',
            'adv_box1_para' => 'required', 
            // 'adv_box1_img' => 'required', 
            'adv_box2_title' => 'required',
            'adv_box2_para' => 'required',
            // 'adv_box2_img' => 'required',
            'adv_box3_title' => 'required',
            'adv_box3_para' => 'required',
            // 'adv_box3_img' => 'required',
            'adv_box4_title' => 'required',
            'adv_box4_para' => 'required',
            // 'adv_box4_img'=>'required',
            'adv_box5_title' => 'required',
            'adv_box5_para' => 'required',
            // 'adv_box5_img' => 'required',
            'adv_box5_para' => 'required',
            'locale' => 'required',
            'language' => 'required',
        ]);
        $updated_params = $request->all();
       
        if ($uploadedFile = $request->file('hero_img_1')) {
            $updated_params['hero_img_1'] = $this->imageUploader->file($uploadedFile)
                ->saveSingleLandingPage();
        }
        if ($uploadedFile = $request->file('hero_img_2')) {
            $updated_params['hero_img_2'] = $this->imageUploader->file($uploadedFile)
                ->saveSingleLandingPage();
        }
        if ($uploadedFile = $request->file('hero_img_3')) {
            $updated_params['hero_img_3'] = $this->imageUploader->file($uploadedFile)
                ->saveSingleLandingPage();
        }
        if ($uploadedFile = $request->file('hero_img_4')) {
            $updated_params['hero_img_4'] = $this->imageUploader->file($uploadedFile)
                ->saveSingleLandingPage();
        }
        if ($uploadedFile = $request->file('hero_img_5')) {
            $updated_params['hero_img_5'] = $this->imageUploader->file($uploadedFile)
                ->saveSingleLandingPage();
        }
         if ($request->hasFile('adv_box1_img')) {
            foreach ($request->file('adv_box1_img') as $file) {
                $updated_params['adv_box1_img']  = $this->imageUploader->file($file)->saveSingleLandingPage();
            }
        }
       if ($request->hasFile('adv_box2_img')) {
            foreach ($request->file('adv_box2_img') as $file) {
                $updated_params['adv_box2_img']  = $this->imageUploader->file($file)->saveSingleLandingPage();
            }
        }
         if ($request->hasFile('adv_box3_img')) {
            foreach ($request->file('adv_box3_img') as $file) {
                $updated_params['adv_box3_img']  = $this->imageUploader->file($file)->saveSingleLandingPage();
            }
        }
         if ($request->hasFile('adv_box4_img')) {
            foreach ($request->file('adv_box4_img') as $file) {
                $updated_params['adv_box4_img']  = $this->imageUploader->file($file)->saveSingleLandingPage();
            }
        }
          if ($request->hasFile('adv_box5_img')) {
            foreach ($request->file('adv_box5_img') as $file) {
                $updated_params['adv_box5_img']  = $this->imageUploader->file($file)->saveSingleLandingPage();
            }
        }
        
        if ($request->hasFile('contact_img')) {
            foreach ($request->file('contact_img') as $file) {
                $updated_params['contact_img']  = $this->imageUploader->file($file)->saveSingleLandingPage();
            }
        }
        $singlelandingpage->update($updated_params);

        // Optionally, return a response
        return response()->json([
            'successMessage' => 'Landing Page updated successfully.',
            'singlelandingpage' => $singlelandingpage,
        ], 201);

    }
    public function destroy(SingleLandingPage $singlelandingpage)
    {
        $singlelandingpage->delete();

        return response()->json([
            'successMessage' => 'Landing Page deleted successfully',
        ]);
    } 

    private function getLocales()
    {
        // return LandingHeader::pluck('locale', 'id');
        return SingleLandingHeader::pluck('language', 'locale');
    }
public function contact_message(Request $request)
{
    // Hidden field that only bots fill in: pretend it worked.
    if ($request->filled('website')) {
        return response()->json(['successMessage' => 'Message created successfully.'], 201);
    }

    $recaptchaOn = (int) config('services.recaptcha.enable_recapcha') === 1;

    $request->validate([
        'name' => 'required|string|max:150',
        'mail' => 'required|email|max:190',
        'subject' => 'required|string|max:190',
        'comments' => 'required|string|max:3000',
        // Required whenever reCAPTCHA is switched on, not only when the browser happens to send it.
        'recaptchaResponse' => $recaptchaOn ? 'required|string' : 'nullable',
    ]);

    if ($recaptchaOn) {
        $recaptchaVerification = Http::asForm()->post('https://www.google.com/recaptcha/api/siteverify', [
            'secret'   => config('services.recaptcha.secret'),
            'response' => $request->recaptchaResponse,
        ])->json();

        if (empty($recaptchaVerification['success'])) {
            return response()->json(['error' => 'reCAPTCHA validation failed.'], 422);
        }
    }

    $created_params = $request->only(['name', 'mail', 'subject', 'comments']);
    LandingEmail::create($created_params);

    // The message is already saved; an email problem must not turn that into an error.
    try {
        if ($to = env('MAIL_FROM_ADDRESS')) {
            Mail::to($to)->send(new LandingContactEmail($created_params));
        }
    } catch (\Throwable $e) {
        \Log::warning('Landing contact email failed: ' . $e->getMessage());
    }

    return response()->json([
        'successMessage' => 'Message created successfully.',
        'created_params' => $created_params,
    ], 201);
}

}
