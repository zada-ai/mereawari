<?php

namespace Modules\WhatsApp\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Languages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\WhatsApp\Models\ConversationFlow;
use Modules\WhatsApp\Models\ConversationStep;
use Modules\WhatsApp\Models\ConversationStepTranslation;

/**
 * Admin editor for the WhatsApp bot's conversational script. Only *content* (prompt text,
 * validation error text, button titles — base language and per-language translations) is
 * editable here; structural wiring (type, action_code, next_step_key, sort, branches) stays
 * code/seeder-only so the flow logic can't be broken from the UI.
 */
class ConversationFlowController extends Controller
{
    public function index(): Response
    {
        $flows = ConversationFlow::query()
            ->where('is_active', true)
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'description']);

        $languages = Languages::query()
            ->where('active', true)
            ->orderByDesc('default_status')
            ->orderBy('name')
            ->get(['code', 'name', 'default_status']);

        return Inertia::render('whatsapp/admin/flows/index', [
            'app_for' => config('whatsapp.app_for'),
            'flows' => $flows,
            'languages' => $languages,
        ]);
    }

    public function steps(Request $request): JsonResponse
    {
        $flowCode = (string) $request->input('flow', 'root');

        $flow = ConversationFlow::query()
            ->where('code', $flowCode)
            ->where('is_active', true)
            ->latest('version')
            ->first();

        if (! $flow) {
            return response()->json(['flow' => null, 'results' => []]);
        }

        $steps = ConversationStep::query()
            ->where('flow_id', $flow->id)
            ->with('translations')
            ->orderBy('sort')
            ->get();

        return response()->json([
            'flow' => $flow,
            'results' => $steps,
        ]);
    }

    public function updateStep(Request $request, ConversationStep $step): JsonResponse
    {
        if (config('whatsapp.app_for') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $data = $request->validate([
            'prompt' => ['nullable', 'string'],
            'error_message' => ['nullable', 'string'],
            'buttons' => ['nullable', 'array'],
            'buttons.*.id' => ['required_with:buttons', 'string'],
            'buttons.*.title' => ['nullable', 'string', 'max:20'],
        ]);

        $updates = [];

        if ($request->has('prompt')) {
            $updates['prompt'] = $data['prompt'];
        }

        if ($request->has('error_message')) {
            $rules = (array) $step->validation_rules;
            $rules['error'] = $data['error_message'];
            $updates['validation_rules'] = $rules;
        }

        if ($request->has('buttons')) {
            $baseButtons = data_get($step->action_config, 'buttons');
            if (is_array($baseButtons) && $baseButtons !== []) {
                $incomingTitlesById = collect($data['buttons'] ?? [])
                    ->filter(fn ($button) => filled(data_get($button, 'title')))
                    ->pluck('title', 'id');

                $mergedButtons = array_map(function (array $button) use ($incomingTitlesById) {
                    $id = (string) ($button['id'] ?? '');

                    return $incomingTitlesById->has($id)
                        ? array_merge($button, ['title' => $incomingTitlesById->get($id)])
                        : $button;
                }, $baseButtons);

                $config = (array) $step->action_config;
                $config['buttons'] = $mergedButtons;
                $updates['action_config'] = $config;
            }
        }

        if ($updates !== []) {
            $step->update($updates);
        }

        return response()->json([
            'successMessage' => 'Step updated.',
            'step' => $step->fresh(['translations']),
        ]);
    }

    public function updateTranslation(Request $request, ConversationStep $step, string $language): JsonResponse
    {
        if (config('whatsapp.app_for') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $language = mb_strtolower(trim($language));
        $isActiveLanguage = Languages::query()->where('code', $language)->where('active', true)->exists();
        if (! $isActiveLanguage) {
            return response()->json(['alertMessage' => 'Unknown or inactive language.'], 422);
        }

        $data = $request->validate([
            'prompt' => ['nullable', 'string'],
            'error_message' => ['nullable', 'string'],
            'buttons' => ['nullable', 'array'],
            'buttons.*.id' => ['required_with:buttons', 'string'],
            'buttons.*.title' => ['nullable', 'string', 'max:20'],
        ]);

        // Blank fields intentionally clear the override so the step falls back to the base
        // (default-language) content — see ConversationEngine::resolveStepContent().
        $translation = ConversationStepTranslation::query()->updateOrCreate(
            ['conversation_step_id' => $step->id, 'language' => $language],
            [
                'prompt' => filled($data['prompt'] ?? null) ? $data['prompt'] : null,
                'error_message' => filled($data['error_message'] ?? null) ? $data['error_message'] : null,
                'buttons' => $data['buttons'] ?? null,
            ]
        );

        return response()->json([
            'successMessage' => 'Translation saved.',
            'translation' => $translation,
        ]);
    }
}
