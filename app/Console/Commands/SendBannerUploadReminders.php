<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use App\Jobs\Notifications\SendPushNotification;
use Kreait\Firebase\Contract\Database;
use Illuminate\Support\Facades\Log;

class SendBannerUploadReminders extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'banner:send-reminders';

    protected $database;

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Send notifications to drivers who have not uploaded their daily banner';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct(Database $database)
    {
        parent::__construct();
        $this->database = $database;
    }

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        $today = Carbon::today()->toDateString();

        // Get drivers who have an active banner promotion plan
        $driversWithPlans = DB::table('drivers as d')
            ->join('users as u', 'u.id', '=', 'd.user_id')
            ->whereNotNull('d.banner_promotion_plan')
            ->whereIn('d.banner_promotion_plan', ['weekly', 'monthly'])
            ->where('d.approve', true)
            ->select('d.id as driver_id', 'd.user_id', 'd.banner_promotion_plan', 'u.name', 'u.lang')
            ->get();

        $notificationCount = 0;

        foreach ($driversWithPlans as $driver) {
            // Check if driver has an active promotion
            $activePromotion = DB::table('driver_banner_promotions')
                ->where('user_id', $driver->user_id)
                ->where('banner_promotion_plan', $driver->banner_promotion_plan)
                ->where('status', 'pending')
                ->orderBy('id', 'desc')
                ->first();

            if (!$activePromotion) {
                continue; // Skip if no active promotion
            }

            // Check if driver has already uploaded today
            $todaySubmission = DB::table('driver_banner_promotions_detail')
                ->where('driver_banner_promotion_id', $activePromotion->id)
                ->where('submission_date', $today)
                ->first();

            if ($todaySubmission) {
                continue; // Skip if already uploaded today
            }

            // Driver has not uploaded today, send notification
            $user = DB::table('users')->where('id', $driver->user_id)->first();

            if ($user) {
                // Check notification channel settings
                $notification = DB::table('notification_channels')
                    ->where('topics', 'Banner Upload Reminder')
                    ->first();

                if ($notification && $notification->push_notification == 1) {
                    // Get user language or default to 'en'
                    $userLang = $user->lang ?? 'en';

                    // Fetch translation
                    $translation = DB::table('notification_channels_translations')
                        ->where('notification_channel_id', $notification->id)
                        ->where('locale', $userLang)
                        ->first();

                    // Fallback to English if no translation
                    if (!$translation) {
                        $translation = DB::table('notification_channels_translations')
                            ->where('notification_channel_id', $notification->id)
                            ->where('locale', 'en')
                            ->first();
                    }

                    $title = $translation->push_title ?? $notification->push_title ?? 'Banner Upload Reminder';
                    $body = strip_tags($translation->push_body ?? $notification->push_body ?? 'Don\'t forget to upload your daily banner to earn your promotion bonus!');

                    dispatch(new SendPushNotification($user, $title, $body));

                    $notificationCount++;
                    $this->info("Notification sent to driver: {$user->name}");
                }
            }
        }

        $this->info("Total notifications sent: {$notificationCount}");
        $this->info('Banner reminder command completed successfully');

        return 0;
    }
}
