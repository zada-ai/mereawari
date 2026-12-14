<?php

namespace App\Services\PingZaar;

use App\ZoneWise\ZoneContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * PZ-FALLBACK: "Send via SMS; Retry via WhatsApp if It Fails".
 * PingZaar accepts the SMS at once and only later knows if the phone could send it.
 * So we remember every OTP SMS, ask PingZaar about it after a minute, and if it
 * failed (or no phone has sent it yet) we send the same OTP by WhatsApp.
 * Runs every minute from the scheduler (routes/console.php).
 */
class PingZaarFallback
{
    public const TABLE = 'pingzaar_sms_fallbacks';
    public const FIRST_CHECK = 30;   // seconds after the SMS
    public const GIVE_UP_WAIT = 75; // still not sent after this -> WhatsApp
    public const MAX_AGE = 600;      // older than this: stop (OTP is useless anyway)

    public static function remember(?int $campaignId, string $to, string $message): void
    {
        if (!$campaignId) {
            return;
        }
        try {
            $zone = null;
            if (class_exists(ZoneContext::class)) {
                $zone = ZoneContext::get()->settingsZone();
            }
            DB::table(self::TABLE)->insert([
                'campaign_id' => $campaignId,
                'mobile' => $to,
                'message' => $message,
                'zone_id' => $zone,
                'check_at' => now()->addSeconds(self::FIRST_CHECK),
                'done' => 0,
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('PZ-FALLBACK remember failed', ['error' => $e->getMessage()]);
        }
    }

    /** installer test: what PingZaar says about one campaign, for every zone that has a token */
    public static function probe(int $campaignId): string
    {
        $out = [];
        $zones = DB::table('third_party_settings')->where('module', 'sms')->where('name', 'pingzaar_sms_token')
            ->whereNotNull('value')->where('value', '<>', '')->pluck('zone_id');
        foreach ($zones as $zone) {
            ZoneContext::get()->setExplicit($zone);
            $token = trim((string) get_sms_settings('pingzaar_sms_token'));
            $r = Http::withToken($token)->acceptJson()->timeout(15)
                ->get('https://app.pingzaar.com/api/v1/messages', ['campaign' => $campaignId]);
            $data = (array) $r->json('data');
            $st = array_map(fn($m) => is_array($m['status'] ?? null) ? ($m['status']['value'] ?? '') : ($m['status'] ?? ''), $data);
            $out[] = ($zone ?: 'DEFAULT') . ' => http ' . $r->status() . ', messages ' . count($data) . ', status: ' . implode(',', array_slice($st, 0, 5));
        }
        return $out ? implode("\n", $out) : 'kisi zone mein sms token nahi';
    }

    public static function run(bool $verbose = false): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }
        $rows = DB::table(self::TABLE)->where('done', 0)->where('check_at', '<=', now())
            ->orderBy('id')->limit(50)->get();

        foreach ($rows as $row) {
            try {
                [$done, $result] = self::check($row);
            } catch (\Throwable $e) {
                [$done, $result] = [false, 'error: ' . $e->getMessage()];
            }
            $age = now()->diffInSeconds($row->created_at, true);
            if (!$done && $age >= self::MAX_AGE) {
                [$done, $result] = [true, 'gave up: ' . $result];
            }
            DB::table(self::TABLE)->where('id', $row->id)->update([
                'done' => $done ? 1 : 0,
                'result' => mb_substr((string) $result, 0, 250),
                'check_at' => now()->addSeconds(60),
            ]);
            if ($verbose) {
                echo "#{$row->id} campaign {$row->campaign_id}: " . ($done ? 'DONE ' : 'wait ') . $result . "\n";
            }
        }
        if ($verbose && $rows->isEmpty()) {
            echo "kuch check karne ko nahi\n";
        }
        // purani rows saaf
        DB::table(self::TABLE)->where('created_at', '<', now()->subDays(7))->delete();
    }

    /** @return array [bool done, string result] */
    protected static function check(object $row): array
    {
        // same zone settings as when the OTP was sent
        if (class_exists(ZoneContext::class)) {
            ZoneContext::get()->setExplicit($row->zone_id);
        }
        $token = trim((string) get_sms_settings('pingzaar_sms_token'));
        if ($token === '') {
            return [true, 'no sms token'];
        }

        $r = Http::withToken($token)->acceptJson()->connectTimeout(5)->timeout(15)
            ->get('https://app.pingzaar.com/api/v1/messages', ['campaign' => $row->campaign_id]);

        if (in_array($r->status(), [401, 403], true)) {
            Log::warning('PZ-FALLBACK: PingZaar token has no view-messages permission');
            return [true, 'token ko view-messages ki ijazat nahi'];
        }
        if (!$r->successful()) {
            return [false, 'pingzaar http ' . $r->status()];
        }

        // sirf isi OTP wala message (content mein OTP hota hai, is liye pakka match)
        $statuses = [];
        foreach ((array) $r->json('data') as $m) {
            if (!is_array($m) || (string) ($m['content'] ?? '') !== (string) $row->message) {
                continue;
            }
            $s = $m['status'] ?? '';
            $statuses[] = is_array($s) ? (string) ($s['value'] ?? '') : (string) $s;
        }
        if (!$statuses) {
            return [false, 'message abhi nahi mila'];
        }
        if (array_intersect($statuses, ['Sent', 'Delivered'])) {
            return [true, 'SMS pahunch gaya'];
        }

        $age = now()->diffInSeconds($row->created_at, true);
        $failed = in_array('Failed', $statuses, true);
        if (!$failed && $age < self::GIVE_UP_WAIT) {
            return [false, 'SMS abhi ' . implode(',', array_unique($statuses))];
        }

        [$ok, $err] = PingZaarOtp::whatsapp($row->mobile, $row->message);
        Log::info('PZ-FALLBACK: SMS ' . ($failed ? 'failed' : 'not sent') . ', WhatsApp ' . ($ok ? 'sent' : 'failed'), [
            'campaign' => $row->campaign_id, 'to' => substr($row->mobile, 0, -4) . '****', 'error' => $ok ? null : $err,
        ]);
        return [true, $ok ? 'WhatsApp bheja' : 'WhatsApp fail: ' . $err];
    }
}
