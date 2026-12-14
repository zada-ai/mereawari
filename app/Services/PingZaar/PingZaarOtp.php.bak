<?php

namespace App\Services\PingZaar;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * PINGZAAR: send the login OTP through PingZaar (SIM SMS and/or WhatsApp).
 * Keys come from Settings > SMS Gateway > PingZaar, so with ZoneWise every
 * zone can have its own token and its own SIM(s).
 */
class PingZaarOtp
{
    /** PZ-FALLBACK: PingZaar campaign id of the last accepted SMS */
    public static ?int $lastCampaign = null;

    /** @return array [bool ok, string error] */
    public static function send(string $countryCode, string $mobile, string $message): array
    {
        $to = self::normalize($countryCode, $mobile);
        if ($to === null) {
            return [false, 'Invalid mobile number'];
        }

        $channel = get_sms_settings('pingzaar_channel') ?: 'sms';
        try { Log::info('PZ-DEBUG', ['zone' => \App\ZoneWise\ZoneContext::get()->settingsZone(), 'channel' => $channel, 'path' => request()->path(), 'cc' => request()->input('country_code') ?: request()->input('country'), 'to' => substr($to, 0, -4) . '****']); } catch (\Throwable $e) {} // PZ-DEBUG
        $errors = [];

        if ($channel === 'both' || $channel === 'wa_first' || $channel === 'whatsapp_first') {
            [$ok, $err] = self::whatsapp($to, $message);
            if ($ok) {
                return [true, ''];
            }
            $errors[] = $err;
            [$ok, $err] = self::sms($to, $message);
            if ($ok) {
                return [true, ''];
            }
            $errors[] = $err;
        } elseif ($channel === 'sms_first') {
            [$ok, $err] = self::sms($to, $message);
            if ($ok) {
                PingZaarFallback::remember(self::$lastCampaign, $to, $message); // PZ-FALLBACK: baad mein check, na pahuncha to WhatsApp
                return [true, ''];
            }
            $errors[] = $err;
            [$ok, $err] = self::whatsapp($to, $message);
            if ($ok) {
                return [true, ''];
            }
            $errors[] = $err;
        } elseif ($channel === 'whatsapp') {
            [$ok, $err] = self::whatsapp($to, $message);
            if ($ok) {
                return [true, ''];
            }
            $errors[] = $err;
        } else {
            [$ok, $err] = self::sms($to, $message);
            if ($ok) {
                return [true, ''];
            }
            $errors[] = $err;
        }

        Log::error('PingZaar OTP failed', ['to' => substr($to, 0, -4) . '****', 'errors' => $errors]);
        return [false, implode(' | ', $errors)];
    }

    protected static function sms(string $to, string $message): array
    {
        $token = trim((string) get_sms_settings('pingzaar_sms_token'));
        if ($token === '') {
            return [false, 'SMS token missing'];
        }
        // blank = all SIMs of the account (PingZaar rotates them); else the listed SIM ids
        $simsRaw = trim((string) get_sms_settings('pingzaar_sims'));
        $sims = '*';
        if ($simsRaw !== '' && $simsRaw !== '*') {
            $ids = array_values(array_filter(array_map('intval', preg_split('/[\s,]+/', $simsRaw))));
            if ($ids) {
                $sims = $ids;
            }
        }
        try {
            $r = Http::withToken($token)->acceptJson()->connectTimeout(5)->timeout(15)
                ->post('https://app.pingzaar.com/api/v1/messages/send', [
                    'sims' => $sims, 'mobile_numbers' => [$to], 'message' => $message,
                ]);
            if ($r->successful() && !empty($r->json('id'))) {
                self::$lastCampaign = (int) $r->json('id');
                Log::info('PingZaar OTP SMS sent', ['id' => $r->json('id')]);
                return [true, ''];
            }
            return [false, 'SMS: ' . substr($r->body(), 0, 200)];
        } catch (\Throwable $e) {
            return [false, 'SMS: ' . $e->getMessage()];
        }
    }

    public static function whatsapp(string $to, string $message): array
    {
        $secret = trim((string) get_sms_settings('pingzaar_wa_secret'));
        $account = trim((string) get_sms_settings('pingzaar_wa_account'));
        if ($secret === '' || $account === '') {
            return [false, 'WhatsApp token or account missing'];
        }
        try {
            $r = Http::asForm()->connectTimeout(5)->timeout(15)
                ->post('https://wa.pingzaar.com/api/send/whatsapp', [
                    'secret' => $secret, 'account' => $account,
                    'recipient' => $to, 'type' => 'text', 'message' => $message,
                ]);
            if ($r->successful() && (int) ($r->json('status') ?? 0) === 200) {
                Log::info('PingZaar OTP WhatsApp sent');
                return [true, ''];
            }
            return [false, 'WhatsApp: ' . substr($r->body(), 0, 200)];
        } catch (\Throwable $e) {
            return [false, 'WhatsApp: ' . $e->getMessage()];
        }
    }

    /** "+92" + "3001234567" / "03001234567" -> "+923001234567" */
    public static function normalize(string $countryCode, string $mobile): ?string
    {
        $cc = preg_replace('/\D/', '', $countryCode);
        $m = preg_replace('/\D/', '', $mobile);
        if ($m === '') {
            return null;
        }
        if ($cc !== '' && strpos($m, $cc) === 0 && strlen($m) > 10) {
            $full = $m;                     // already has country code
        } else {
            $full = $cc . ltrim($m, '0');
        }
        return strlen($full) >= 10 ? '+' . $full : null;
    }
}
