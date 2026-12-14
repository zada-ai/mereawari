<?php

namespace App\Http\Controllers;
use Inertia\Inertia;
use App\Models\ThirdPartySetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class AISetupController extends Controller
{
    public function index() {
        $settings = ThirdPartySetting::where('module', 'ai-setup')->pluck('value', 'name')->toArray();
        return Inertia::render('pages/ai-setup/index', [
            'app_for'=>env('APP_FOR'),
            'settings' => $settings,
        ]);
    }

    public function update(Request $request)
    {
        $settings = $request->only([
            'enable_open_ai_setup',
            'open_ai_api_key',
            'open_ai_organization_name',
        ]);

        ThirdPartySetting::where('module', 'ai-setup')->delete();

        foreach ($settings as $key => $setting) {
            ThirdPartySetting::create(['name' => $key, 'value' => $setting, 'module' => 'ai-setup']);
        }

        return response()->json(['message' => 'AI setup details updated successfully'], 201);
    }


public function generateAiLandingText(Request $request)
    {
        $type = $request->type;
        $value = $request->value;

         if (in_array($type, ['about_lists', 'req_lists', 'vechile_req_lists', 'doc_req_lists'])) {
            $prompt = "Generate a list separated by commas (,) for the following content: {$value}.
            Do not use numbers, bullets, or any extra text.
            Return only comma-separated items.";
        } else {
            $prompt = "Generate {$type} based on this input: {$value}";
        }

        $api_key = ThirdPartySetting::where('module', 'ai-setup')->where('name', 'open_ai_api_key')->value('value');
        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . $api_key,
        ])->post('https://api.openai.com/v1/chat/completions', [
            'model' => 'gpt-4.1-mini',
            'messages' => [
                ['role' => 'user', 'content' => $prompt]
            ],
        ]);

        $data = $response->json();

        $text = $data['choices'][0]['message']['content'] ?? '';

        return response()->json([
            'text' => trim($text)
        ]);
    }

}
