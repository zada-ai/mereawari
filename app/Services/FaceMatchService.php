<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class FaceMatchService
{
    protected string $apiKey;
    protected string $apiSecret;
    protected string $endpoint = 'https://api-us.faceplusplus.com/facepp/v3/compare';

    public function __construct()
    {
        $this->apiKey = config('services.facepp.key');
        $this->apiSecret = config('services.facepp.secret');
    }

    public function compare(string $cnicImagePath, string $selfieImagePath): array
    {
        $response = Http::asMultipart()
            ->attach('image_file1', file_get_contents($cnicImagePath), 'cnic.jpg')
            ->attach('image_file2', file_get_contents($selfieImagePath), 'selfie.jpg')
            ->post($this->endpoint, [
                'api_key' => $this->apiKey,
                'api_secret' => $this->apiSecret,
            ]);

        return $response->json();
    }
}
