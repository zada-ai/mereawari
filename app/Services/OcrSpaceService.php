<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OcrSpaceService
{
    protected string $apiKey;
    protected string $endpoint = 'https://api.ocr.space/parse/image';

    public function __construct()
    {
        $this->apiKey = config('services.ocrspace.key');
    }

    /**
     * Sends a local file to OCR.space and returns the parsed text (or null on failure).
     *
     * @param string      $absoluteFilePath
     * @param string|null $language  Pass null to let Engine 3 auto-detect. Ignored-ish by
     *                                Engine 3 anyway, but still required by Engine 1/2.
     * @param int         $engine    1, 2, or 3. Defaults to config value or 3.
     */
    public function extractText(
        string $absoluteFilePath,
        ?string $language = null,
        ?int $engine = null
    ): ?string {
        if (!is_readable($absoluteFilePath)) {
            Log::error('OCR.space: file not readable', ['path' => $absoluteFilePath]);
            return null;
        }

        $engine = $engine ?? (int) config('services.ocrspace.engine', 3);

        // Engine 3 auto-detects language; only force a language code for Engine 1/2.
        $language = $language ?? ($engine === 3 ? null : 'eng');

        // $payload = [
        //     'apikey'            => $this->apiKey,
        //     'OCREngine'         => $engine,
        //     'scale'             => 'true',
        //     'detectOrientation' => 'true',
        //     'filetype'          => $this->resolveFileType($absoluteFilePath),
        //     'isTable'           => 'true',
        // ];
        $payload = [
            'apikey'            => $this->apiKey,
            'OCREngine'         => $engine,
            'isOverlayRequired' => 'true',
            'isTable'           => 'false',
            'scale'             => 'false',
            'detectOrientation' => 'false',
            'filetype'          => $this->resolveFileType($absoluteFilePath),
        ];

        if ($language !== null) {
            $payload['language'] = $language;
        }

        try {
            // Engine 3 is slower on larger files/PDFs — give it more headroom.
            $timeout = config('services.ocrspace.timeout', $engine === 3 ? 120 : 60);

            $response = Http::timeout($timeout)
                ->attach('file', file_get_contents($absoluteFilePath), basename($absoluteFilePath))
                ->post($this->endpoint, $payload);

            if (!$response->successful()) {
                Log::warning('OCR.space HTTP error', [
                    'status' => $response->status(),
                    'body'   => $response->body(),
                ]);
                return null;
            }

            $data = $response->json();

            if (!is_array($data) || ($data['IsErroredOnProcessing'] ?? true) === true) {
                Log::warning('OCR.space processing error', ['response' => $data]);
                return null;
            }

            $text = collect($data['ParsedResults'] ?? [])
                ->pluck('ParsedText')
                ->implode("\n");

            return trim($text) !== '' ? $text : null;
        } catch (\Throwable $e) {
            Log::error('OCR.space request failed: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * OCR.space's autodetection can misfire on some images; passing an
     * explicit filetype improves reliability.
     */
    protected function resolveFileType(string $path): string
    {
        $ext = strtoupper(pathinfo($path, PATHINFO_EXTENSION));

        return match ($ext) {
            'JPG', 'JPEG' => 'JPG',
            'PNG'  => 'PNG',
            'GIF'  => 'GIF',
            'BMP'  => 'BMP',
            'TIF', 'TIFF' => 'TIF',
            'PDF'  => 'PDF',
            default => 'JPG',
        };
    }
}
