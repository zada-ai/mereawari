<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ManagesLandingCms;
use App\Http\Controllers\Web\BaseController;
use App\Models\Languages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * "Translate from default language" for the landing CMS tabs. It only returns the translated
 * text; the admin reviews it in the form and saves, so nothing is published automatically.
 */
class LandingTranslateController extends BaseController
{
    use ManagesLandingCms;

    private const MODEL = 'gpt-4.1-mini';

    /** Legal pages are long, so the HTML body is translated in pieces below this size. */
    private const CHUNK_CHARS = 6000;

    public function translate(Request $request): JsonResponse
    {
        if (! $this->cmsAiEnabled()) {
            return response()->json(['message' => 'AI translation is not enabled.'], 422);
        }

        $data = $request->validate([
            'kind' => 'required|in:module,page,section,category',
            'from' => 'required|string|max:20',
            'to' => 'required|string|max:20|different:from',
            'fields' => 'required|array',
        ]);

        $locales = $this->cmsLocaleCodes();

        if (! in_array(strtolower($data['from']), $locales, true) || ! in_array(strtolower($data['to']), $locales, true)) {
            return response()->json(['message' => 'Unknown language.'], 422);
        }

        $from = $this->languageName($data['from']);
        $to = $this->languageName($data['to']);

        set_time_limit(300);

        try {
            $fields = match ($data['kind']) {
                'module' => $this->translateModule($data['fields'], $from, $to),
                'section' => $this->translateSection($data['fields'], $from, $to),
                'category' => $this->translateCategory($data['fields'], $from, $to),
                default => $this->translatePage($data['fields'], $from, $to),
            };
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 502);
        }

        return response()->json(['fields' => $fields]);
    }

    private function translateModule(array $fields, string $from, string $to): array
    {
        $payload = [
            'name' => (string) ($fields['name'] ?? ''),
            'tagline' => (string) ($fields['tagline'] ?? ''),
            'cta_label' => (string) ($fields['cta_label'] ?? ''),
            'steps' => array_values(array_map(fn ($step) => [
                'title' => (string) ($step['title'] ?? ''),
                'text' => (string) ($step['text'] ?? ''),
            ], $fields['steps'] ?? [])),
        ];

        $translated = $this->translateJson($payload, $from, $to);

        return [
            'name' => (string) ($translated['name'] ?? ''),
            'tagline' => (string) ($translated['tagline'] ?? ''),
            'cta_label' => (string) ($translated['cta_label'] ?? ''),
            'steps' => array_values(array_map(fn ($step) => [
                'title' => (string) ($step['title'] ?? ''),
                'text' => (string) ($step['text'] ?? ''),
            ], $translated['steps'] ?? [])),
        ];
    }

    /** A landing section: its heading plus the label and text of each item (matched by position). */
    private function translateSection(array $fields, string $from, string $to): array
    {
        $payload = [
            'title' => (string) ($fields['title'] ?? ''),
            'subtitle' => (string) ($fields['subtitle'] ?? ''),
            'extra' => array_map('strval', $fields['extra'] ?? []),
            'items' => array_values(array_map(fn ($item) => [
                'title' => (string) ($item['title'] ?? ''),
                'text' => (string) ($item['text'] ?? ''),
                'extra' => array_map('strval', (array) ($item['extra'] ?? [])),
            ], $fields['items'] ?? [])),
        ];

        $translated = $this->translateJson($payload, $from, $to);

        return [
            'title' => (string) ($translated['title'] ?? ''),
            'subtitle' => (string) ($translated['subtitle'] ?? ''),
            'extra' => array_map('strval', (array) ($translated['extra'] ?? [])),
            'items' => array_values(array_map(fn ($item) => [
                'title' => (string) ($item['title'] ?? ''),
                'text' => (string) ($item['text'] ?? ''),
                'extra' => array_map('strval', (array) ($item['extra'] ?? [])),
            ], $translated['items'] ?? [])),
        ];
    }

    /** A courier parcel category: a short name and a one-line description. */
    private function translateCategory(array $fields, string $from, string $to): array
    {
        $translated = $this->translateJson([
            'name' => (string) ($fields['name'] ?? ''),
            'description' => (string) ($fields['description'] ?? ''),
        ], $from, $to);

        return [
            'name' => (string) ($translated['name'] ?? ''),
            'description' => (string) ($translated['description'] ?? ''),
        ];
    }

    private function translatePage(array $fields, string $from, string $to): array
    {
        $title = $this->translateJson(['title' => (string) ($fields['title'] ?? '')], $from, $to);

        return [
            'title' => (string) ($title['title'] ?? ''),
            'body' => $this->translateHtml((string) ($fields['body'] ?? ''), $from, $to),
        ];
    }

    /** Translate every string value of a JSON structure, keeping keys and shape. */
    private function translateJson(array $payload, string $from, string $to): array
    {
        $text = $this->complete(
            "You translate website copy from {$from} to {$to}. You receive a JSON object. Translate every string value, "
            . 'keep every key and the structure unchanged, leave empty strings empty, and keep brand names unchanged. '
            . 'Reply with the JSON object only.',
            json_encode($payload, JSON_UNESCAPED_UNICODE),
            true
        );

        $decoded = json_decode($text, true);

        if (! is_array($decoded)) {
            throw new RuntimeException('The translation service returned an unreadable response.');
        }

        return $decoded;
    }

    private function translateHtml(string $html, string $from, string $to): string
    {
        if (trim(strip_tags($html)) === '') {
            return $html;
        }

        $system = "You translate HTML documents from {$from} to {$to}. Translate only the visible text. Keep every HTML tag, "
            . 'attribute, link and entity exactly as it is. Do not add commentary or code fences. Reply with the HTML only.';

        $translated = [];

        foreach ($this->chunkHtml($html) as $chunk) {
            $translated[] = $this->stripFences($this->complete($system, $chunk));
        }

        return implode('', $translated);
    }

    /** Split after block-level closing tags and group the pieces into chunks of about CHUNK_CHARS. */
    private function chunkHtml(string $html): array
    {
        $pieces = preg_split('#(?<=</p>|</ul>|</ol>|</h[1-6]>|</div>|</table>|</blockquote>)#i', $html, -1, PREG_SPLIT_NO_EMPTY);
        $chunks = [];
        $current = '';

        foreach ($pieces as $piece) {
            if ($current !== '' && strlen($current) + strlen($piece) > self::CHUNK_CHARS) {
                $chunks[] = $current;
                $current = '';
            }

            $current .= $piece;
        }

        if ($current !== '') {
            $chunks[] = $current;
        }

        return $chunks;
    }

    private function complete(string $system, string $user, bool $json = false): string
    {
        $body = [
            'model' => self::MODEL,
            'temperature' => 0.2,
            'messages' => [
                ['role' => 'system', 'content' => $system],
                ['role' => 'user', 'content' => $user],
            ],
        ];

        if ($json) {
            $body['response_format'] = ['type' => 'json_object'];
        }

        $response = Http::withToken(env('OPEN_AI_API_KEY'))
            ->timeout(120)
            ->post('https://api.openai.com/v1/chat/completions', $body);

        if (! $response->successful()) {
            throw new RuntimeException('The translation service is unavailable. Please try again.');
        }

        return trim((string) $response->json('choices.0.message.content'));
    }

    private function stripFences(string $text): string
    {
        return trim(preg_replace('/^```(?:html)?\s*|\s*```$/i', '', trim($text)));
    }

    private function languageName(string $code): string
    {
        return Languages::whereRaw('LOWER(code) = ?', [strtolower($code)])->value('name') ?? $code;
    }
}
