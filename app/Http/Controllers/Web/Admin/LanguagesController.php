<?php

namespace App\Http\Controllers\Web\Admin;
use Inertia\Inertia;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Models\Languages;
use Illuminate\Support\Facades\File;
use App\Base\Libraries\QueryFilter\QueryFilterContract;
use App\Models\Admin\ServiceLocation;
use Google\Cloud\Translate\V2\TranslateClient;  
use App\Models\Admin\AdminNotification;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Session;

class LanguagesController extends Controller
{
    public function index()
    {
         if (access()->hasRole('franchise_owner')) {
            return redirect()->route('franchiseowner.dashboard');
        }
        return Inertia::render('pages/languages/index',['app_for'=>env('APP_FOR')]);
    }


    public function CurrenetLanguagelist()
    {
        // $path = public_path() . "/lang/lang.json"; 

        // $language = json_decode(file_get_contents($path), true); 

        $language_list = Languages::where('active',true)->get();
        
        return response()->json(['success'=>true,'message'=>'success','data'=>$language_list]);


    }

    public function serviceLocationlist()
    {
  
        $service_location = get_user_locations(auth()->user());

        if(auth()->user()->belongsToRole('super-admin')){

            $service_location = json_decode(json_encode($service_location));
            $all_location = [
                'id' => "all",
                'name' => "All",
            ];
            array_unshift($service_location,$all_location);
        }
        
        return response()->json(['success'=>true,'message'=>'success','data'=>$service_location]);

    }

    public function adminNotification()
    {
  
        $adminNotication = AdminNotification::where('is_read', false)->get();
        
        return response()->json(['success'=>true,'message'=>'success','data'=>$adminNotication]);

    }
    // readNotification
    public function readNotification(Request $request)
    {
        // dd($request->has('id'));

        if($request->has('id'))
        {
            $adminNotication = AdminNotification::where('id', $request->id)->update(['is_read'=> true]);

        }else{

            $adminNotication = AdminNotification::where('is_read', 0)->get();

            foreach($adminNotication as $notification)
            {
                $notification->update(['is_read'=>true]);
            }

        }

        
        return response()->json(['success'=>true,'message'=>'success']);

    }        
    public function list(QueryFilterContract $queryFilter)
    {
        
        $query = Languages::query();

        $results = $queryFilter->builder($query)->paginate();

        return response()->json([
            'results' => $results->items(),
            'paginator' => $results,
        ]);

       
    }


    public function create()
    {

        if(env('APP_FOR') == 'demo') {
            return redirect('/languages');
        }
        return Inertia::render('pages/languages/create');
    }


    public function store(Request $request)
    {
        $explode_data = explode(',', $request->code);

        $code = $explode_data[0];
        $name = $explode_data[1];

            $explode_data      = explode(',', $request->language);
            $folderPath        = public_path("/lang/en");
            $destinationFolder = public_path("/lang/".$code); 

            if (!is_dir($destinationFolder)) { 
                File::makeDirectory($destinationFolder, 0777, true); 
           
                if (is_dir($folderPath)) {
                    $files = File::files($folderPath);
                    foreach ($files as $file) {
                        $filename    = pathinfo($file, PATHINFO_FILENAME);
                        $extension   = pathinfo($file, PATHINFO_EXTENSION);
                        $newFilename = $filename . '.' . $extension; 
                        File::copy($file, $destinationFolder . '/' . $newFilename);
                        
                    }
                    
                $Languages = Languages::create([
                'name'=>$name,
                'code'=>$code,
                'direction'=>$request->direction]);
                    
            return response()->json([
            'successMessage' => 'Language created successfully.',
        ], 201);
                  
                } else {
                    return response()->json([
                        'alertMessage' => 'Translation not found.',
                    ], 400);
                }

            }



       return $this->respondSuccess();
        
    }  
    public function delete($id)
    {
        // Find the language by ID
        $language = Languages::find($id);

        if ($language) {
            // Get the language code
            $code = $language->code;

            // Define the folder path
            $destinationFolder = public_path("/lang/" . $code);

            // Check if the folder exists
            if (is_dir($destinationFolder)) {
                // Delete the folder and its contents
                File::deleteDirectory($destinationFolder);
            }

            // Delete the language from the database
            $language->delete();

            return response()->json([
                'successMessage' => 'Language deleted successfully',
            ], 201);
        }

        return response()->json([
            'alertMessage' => 'Language not found.',
        ], 404);
    }

    public function status(Request $request, Languages $language)
    {
        if(env('APP_FOR') == 'demo'){
            return response()->json([
                'alertMessage' => 'You are not Authorized'
            ], 403);
        }
        $request->validate([ 'status_type' => 'required|string' ]);
        if ($request->status_type == "status") {
            $updated_status = $language->active ? 0 : 1;
            $language->active = $updated_status;

        } 

        $language->save();
        return response()->json(['status' => 'success', 'check_status' => $updated_status  ]);
    }


    // Browse
    public function browse(Request $request, $id)
    {
        $language = Languages::find($id); // Adjust as needed to fetch the language data
        $name = $language->name;
        $code = $language->code;

        return Inertia::render('pages/languages/browse',['language_id'=>$id,'language_name'=>$name,'language_code'=>$code,'app_for'=>env('APP_FOR'),]);

    }


    // Load Translation
    public function loadTranslation($id){
        $group = request()->group;   
        
        $code = Languages::where('id',$id)->pluck('code')->first();

        $default_lang_path = public_path('lang/en/'.$group.'.json');
        $translated_lang_path = public_path('lang/'.$code.'/'.$group.'.json');

        // Store App was added after existing locales; seed its file on first browse.
        if ($group === 'store_app' && ! file_exists($translated_lang_path)) {
            File::ensureDirectoryExists(dirname($translated_lang_path));
            File::copy($default_lang_path, $translated_lang_path);
        }

        $default_lang_data = $this->getTranslationContentFromFilePath($default_lang_path);
        

    $translated_data = $this->getTranslationContentFromFilePath($translated_lang_path);


  $data = [];
  $i = 0;
foreach ($default_lang_data as $key => $current_value) {

  $translated_value = isset($translated_data[$key]) ? $translated_data[$key] : $current_value;

  $data[$i]['key_value'] = $key;
  $data[$i]['current_value'] = $current_value;
  $data[$i]['translated_value'] = $translated_value;
  $i++;

}


  return $this->respondSuccess($data);
        
    }

    public function downloadTranslation($id)
    {
        $group = request()->group;
        $code = Languages::where('id', $id)->pluck('code')->first();
    
        $translated_lang_path = public_path('lang/' . $code . '/' . $group . '.json');
    
        if (!file_exists($translated_lang_path)) {
            abort(404, 'File not found');
        }
    
        $translated_data = json_decode(file_get_contents($translated_lang_path), true);
    
        // Re-encode the data with JSON_UNESCAPED_UNICODE to preserve the Unicode characters
        $encodedData = json_encode($translated_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    
        // Create a response for file download
        return response($encodedData, 200, [
            'Content-Type' => 'application/json',
            'Content-Disposition' => 'attachment; filename="' . $group . '_' . $code . '.json"',
        ]);
    }
    



    public function getTranslationContentFromFilePath($default_lang_path)
    {

        // Check if the file exists and is readable
    if (file_exists($default_lang_path) && is_readable($default_lang_path)) {

    // Use file_get_contents() or fopen() to read the file content
    $default_lang_content = file_get_contents($default_lang_path); // Option 1: Simpler approach
  
    // Decode the JSON data
    $default_lang = json_decode($default_lang_content, true); // Use true for associative array
    
    // Check if decoding was successful and the 'pages_names' object exists
    if (is_array($default_lang)) {
        // Access and print the content of the 'pages_names' object
      return $default_lang_data = $default_lang;

     
    } else {

        return $this->respondInternalError();
        // TODO return exception 
    }
  } else {

    return $this->respondInternalError();
    // TODO return exception
    // echo "Error: File not found or not readable.\n";
  }

    }

    /**
     * Update Translate
     * 
     * 
     * */
    public function updateTranslate($id, Request $request){

        $code = Languages::where('id',$id)->pluck('code')->first();
        
        // Prefer translated_value; keep current_value for backward compatibility with older UI.
        $keyword = $request->input('translated_value', $request->input('current_value'));

        $group = $request->group;

        $key_value = $request->key_value;

        $translated_lang_path = public_path('lang/'.$code.'/'.$group.'.json');

        if (! file_exists($translated_lang_path)) {
            return response()->json(['success' => false, 'message' => 'Translation file not found.'], 404);
        }

        $translated_lang_data = json_decode(File::get($translated_lang_path), true) ?: [];

        $translated_lang_data[$key_value] = $keyword;

        $encodedData = json_encode($translated_lang_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

        File::put($translated_lang_path, $encodedData); 

        return response()->json(['success'=>true,'message'=>'success','data'=>$keyword]);



    }

    /**
     * Search translation keys/values across all language groups for a locale.
     */
    public function searchTranslation($id, Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json([
                'success' => true,
                'data' => [],
                'message' => 'Enter at least 2 characters',
            ]);
        }

        $code = Languages::where('id', $id)->pluck('code')->first();
        if (! $code) {
            return response()->json(['success' => false, 'message' => 'Language not found.'], 404);
        }

        $needle = mb_strtolower($q);
        $limit = min(max((int) $request->query('limit', 100), 1), 200);
        $matches = [];

        foreach ($this->translationGroups() as $group) {
            $defaultPath = public_path('lang/en/'.$group.'.json');
            $targetPath = public_path('lang/'.$code.'/'.$group.'.json');

            if (! file_exists($defaultPath) || ! is_readable($defaultPath)) {
                continue;
            }

            $defaultData = json_decode(File::get($defaultPath), true);
            if (! is_array($defaultData)) {
                continue;
            }

            $translatedData = [];
            if (file_exists($targetPath) && is_readable($targetPath)) {
                $translatedData = json_decode(File::get($targetPath), true) ?: [];
            }

            foreach ($defaultData as $key => $english) {
                $translated = $translatedData[$key] ?? $english;
                $haystacks = [
                    mb_strtolower((string) $key),
                    mb_strtolower((string) $english),
                    mb_strtolower((string) $translated),
                ];

                $hit = false;
                foreach ($haystacks as $hay) {
                    if ($hay !== '' && mb_strpos($hay, $needle) !== false) {
                        $hit = true;
                        break;
                    }
                }

                if (! $hit) {
                    continue;
                }

                $matches[] = [
                    'group' => $group,
                    'key_value' => $key,
                    'current_value' => $english,
                    'translated_value' => $translated,
                    'is_missing' => (string) $translated === (string) $english || $translated === '' || $translated === null,
                ];

                if (count($matches) >= $limit) {
                    return response()->json([
                        'success' => true,
                        'data' => $matches,
                        'truncated' => true,
                        'limit' => $limit,
                    ]);
                }
            }
        }

        return response()->json([
            'success' => true,
            'data' => $matches,
            'truncated' => false,
            'limit' => $limit,
        ]);
    }

    /**
     * Known translation JSON groups (same as browse UI dropdown).
     *
     * @return list<string>
     */
    protected function translationGroups(): array
    {
        return [
            'pages_names',
            'view_pages_1',
            'view_pages_2',
            'view_pages_3',
            'error_messages',
            'success_messages',
            'push_notifications',
            'wallet_remarks',
            'user_app',
            'driver_app',
            'store_app',
            'invoice_translation',
        ];
    }


    /**
     * Auto Translate 
     * 
     * */
    public function autoTranslate($id, Request $request){


        $code = Languages::where('id',$id)->pluck('code')->first();

        $keyword = $request->current_value;

        $group = $request->group;

        $key_value = $request->key_value;

        $default_lang_path = public_path('lang/en/'.$group.'.json');
        $translated_lang_path = public_path('lang/'.$code.'/'.$group.'.json');

        File::ensureDirectoryExists(dirname($translated_lang_path));
        if (! file_exists($translated_lang_path)) {
            if (file_exists($default_lang_path)) {
                File::copy($default_lang_path, $translated_lang_path);
            } else {
                File::put($translated_lang_path, '{}');
            }
        }

        $translated_lang_data = json_decode(File::get($translated_lang_path), true) ?: [];

        $result = $this->googleTranslate($keyword,$code);

        $translated_lang_data[$key_value] = $result;

        $encodedData = json_encode($translated_lang_data, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE);

        File::put($translated_lang_path, $encodedData); 

        return response()->json(['success'=>true,'message'=>'success','data'=>$result]);

    }

   /**
    * Auto Translate All keywords
    * 
    * */ 
   public function autoTranslateAll($id, Request $request)
   {
        // Large locale files (user_app has 2600+ keys) cannot be translated one HTTP
        // call per key inside a single web request without timing out. We translate
        // concurrently in small pools, save progress to disk incrementally, skip keys
        // that are already translated (so the action is RESUMABLE — clicking again
        // continues where it left off), and keep running even if the browser aborts.
        @set_time_limit(0);
        @ignore_user_abort(true);

        $code = Languages::where('id', $id)->pluck('code')->first();
        $group = $request->group;

        $default_lang_path = public_path('lang/en/'.$group.'.json');
        $target_lang_path  = public_path('lang/'.$code.'/'.$group.'.json');

        if (! file_exists($default_lang_path)) {
            return response()->json(['success' => false, 'message' => 'Default English file not found for group: '.$group], 404);
        }

        File::ensureDirectoryExists(dirname($target_lang_path));

        $default_lang_data = json_decode(File::get($default_lang_path), true) ?: [];

        $translated_lang_data = [];
        if (file_exists($target_lang_path)) {
            $translated_lang_data = json_decode(File::get($target_lang_path), true) ?: [];
        }

        // Only translate keys whose value is a non-empty string and still untranslated.
        // Some locale files contain nested arrays/objects — copy those through untouched
        // (never cast an array to string, that throws "Array to string conversion").
        $pending = [];
        foreach ($default_lang_data as $key => $english) {
            if (! is_string($english)) {
                if (! array_key_exists($key, $translated_lang_data)) {
                    $translated_lang_data[$key] = $english;
                }
                continue;
            }

            if (! array_key_exists($key, $translated_lang_data) || ! is_string($translated_lang_data[$key])) {
                $translated_lang_data[$key] = $english;
            }

            $current = $translated_lang_data[$key];
            if ($current === '' || $current === $english) {
                $pending[$key] = $english;
            }
        }

        $concurrency = 15;
        $saveEvery   = 100;
        $sinceSave   = 0;

        foreach (array_chunk($pending, $concurrency, true) as $chunk) {
            try {
                $responses = \Illuminate\Support\Facades\Http::pool(function ($pool) use ($chunk, $code) {
                    $requests = [];
                    foreach ($chunk as $key => $english) {
                        $requests[] = $pool->as((string) $key)
                            ->timeout(15)
                            ->withHeaders(['User-Agent' => 'Mozilla/5.0'])
                            ->get('https://translate.googleapis.com/translate_a/single', [
                                'client' => 'gtx',
                                'sl'     => 'auto',
                                'tl'     => $code,
                                'dt'     => 't',
                                'q'      => $english,
                            ]);
                    }

                    return $requests;
                });
            } catch (\Throwable $e) {
                // Whole pool failed — leave this chunk's keys as English (still pending), continue.
                $responses = [];
            }

            foreach ($chunk as $key => $english) {
                $translated = $english;
                $resp = $responses[(string) $key] ?? null;

                try {
                    if ($resp && ! ($resp instanceof \Throwable) && $resp->ok()) {
                        $data = $resp->json();
                        if (is_array($data) && isset($data[0]) && is_array($data[0])) {
                            $buffer = '';
                            foreach ($data[0] as $segment) {
                                if (isset($segment[0]) && is_string($segment[0])) {
                                    $buffer .= $segment[0];
                                }
                            }
                            if ($buffer !== '') {
                                $translated = $buffer;
                            }
                        }
                    }
                } catch (\Throwable $e) {
                    // Keep English fallback; this key stays "pending" for the next run.
                }

                $translated_lang_data[$key] = $translated;
                $sinceSave++;
            }

            if ($sinceSave >= $saveEvery) {
                File::put($target_lang_path, json_encode($translated_lang_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
                $sinceSave = 0;
            }
        }

        File::put($target_lang_path, json_encode($translated_lang_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        return $this->loadTranslation($id);

   }

   /**
    * Google Translate
    * 
    * */
   public function googleTranslate($keyword, $target_lang)
   {
        $apiKey = get_map_settings('google_map_key_for_distance_matrix');

        if (!empty($apiKey)) {
            try {
                $translate = new TranslateClient([
                    'key' => $apiKey,
                ]);

                $result = $translate->translate($keyword, [
                    'target' => $target_lang,
                ]);

                if (!empty($result['text'])) {
                    return $result['text'];
                }
            } catch (\Throwable $e) {
                // Fall back to public Google Translate endpoint below if Cloud Translate API is not enabled on the key
            }
        }

        try {
            $resp = \Illuminate\Support\Facades\Http::timeout(10)
                ->withHeaders(['User-Agent' => 'Mozilla/5.0'])
                ->get('https://translate.googleapis.com/translate_a/single', [
                    'client' => 'gtx',
                    'sl' => 'auto',
                    'tl' => $target_lang,
                    'dt' => 't',
                    'q' => $keyword,
                ]);

            if ($resp->ok()) {
                $data = $resp->json();
                if (is_array($data) && isset($data[0]) && is_array($data[0])) {
                    $translated = '';
                    foreach ($data[0] as $segment) {
                        if (isset($segment[0]) && is_string($segment[0])) {
                            $translated .= $segment[0];
                        }
                    }
                    if ($translated !== '') {
                        return $translated;
                    }
                }
            }
        } catch (\Throwable $e) {
        }

        return $keyword;
   }

   function updateAppLocale(Languages $lang)
   {
        if(env('APP_FOR') == 'demo'){
            return response()->json([
                'alertMessage' => 'You are not Authorized'
            ], 403);
        }
        Languages::where('default_status',1)->update(['default_status'=>0]);

        Languages::where('id',$lang->id)->update(['default_status'=>1]);

        $locale = Languages::where('default_status',1)->first()->code;


        return response()->json([
            'successMessage' => 'Language Updated successfully.',
        ], 201);
   }
}

