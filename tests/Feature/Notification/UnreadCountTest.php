<?php

namespace Tests\Feature\Notification;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The Home bell's dot: how many notifications the signed-in user has not opened yet.
 */
class UnreadCountTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('users', function ($t) {
            $t->increments('id');
            $t->string('name')->nullable();
            $t->softDeletes();
        });
        Schema::create('user_driver_notifications', function ($t) {
            $t->string('id')->primary();
            $t->string('notify_id')->nullable();
            $t->unsignedInteger('user_id')->nullable();
            $t->unsignedInteger('driver_id')->nullable();
            $t->boolean('is_read')->default(false);
            $t->timestamps();
            $t->softDeletes();
        });
    }

    private function note(int $user, bool $read = false): void
    {
        DB::table('user_driver_notifications')->insert(['id' => (string) \Illuminate\Support\Str::uuid(), 'notify_id' => 'n', 'user_id' => $user, 'is_read' => $read]);
    }

    private function unread(int $userId): int
    {
        Sanctum::actingAs(\App\Models\User::query()->findOrFail($userId));

        return $this->getJson('/api/v1/notifications/unread-count')->assertOk()->json('data.count');
    }

    public function test_only_the_signed_in_users_unopened_notifications_count(): void
    {
        $me = DB::table('users')->insertGetId(['name' => 'Me']);
        $other = DB::table('users')->insertGetId(['name' => 'Other']);
        $this->note($me);
        $this->note($me);
        $this->note($me, read: true);
        $this->note($other);

        $this->assertSame(2, $this->unread($me));
        $this->assertSame(1, $this->unread($other));
    }

    public function test_nothing_unread_is_zero(): void
    {
        $me = DB::table('users')->insertGetId(['name' => 'Me']);
        $this->note($me, read: true);

        $this->assertSame(0, $this->unread($me));
    }

    public function test_it_needs_a_signed_in_user(): void
    {
        $this->getJson('/api/v1/notifications/unread-count')->assertUnauthorized();
    }
}
