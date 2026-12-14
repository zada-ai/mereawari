<?php

namespace Tests\Feature\Ecommerce\Concerns;

use Illuminate\Support\Facades\Bus;
use Kreait\Firebase\Contract\Database;

/**
 * A recording stand-in for Firebase Realtime Database plus a fake push queue, for tests of the order
 * notifier and everything that triggers it. `$tree` maps a path to the last value written there (null once
 * removed); `$firebaseDown` makes every Firebase call throw.
 */
trait RecordsFirebase
{
    /** @var array<string, mixed> */
    public array $tree = [];

    public bool $firebaseDown = false;

    protected function recordFirebase(): void
    {
        Bus::fake();

        $test = $this;
        $db = \Mockery::mock(Database::class);
        $db->shouldReceive('getReference')->andReturnUsing(function (?string $path = null) use ($test) {
            if ($test->firebaseDown) {
                throw new \RuntimeException('firebase down');
            }

            return new class($path, $test) extends \Kreait\Firebase\Database\Reference
            {
                public function __construct(private string $p, private object $t)
                {
                }

                public function set($value): static
                {
                    $this->t->tree[$this->p] = $value;

                    return $this;
                }

                public function remove(): static
                {
                    $this->t->tree[$this->p] = null;

                    return $this;
                }
            };
        });
        $this->app->instance(Database::class, $db);
    }

    /** Paths written (and not removed since) that start with $prefix. @return list<string> */
    protected function pathsUnder(string $prefix): array
    {
        return array_values(array_filter(array_keys(array_filter($this->tree, fn ($v) => $v !== null)), fn ($p) => str_starts_with($p, $prefix)));
    }

    /** Pushes queued to the user holding this FCM token. @return list<array{title: string, body: string, data: array}> */
    protected function pushesTo(string $token): array
    {
        $out = [];
        foreach (Bus::dispatched(\App\Jobs\Notifications\SendPushNotification::class) as $job) {
            $ref = new \ReflectionClass($job);
            if ($ref->getProperty('user')->getValue($job)->fcm_token !== $token) {
                continue;
            }
            $out[] = [
                'title' => $ref->getProperty('title')->getValue($job),
                'body' => $ref->getProperty('body')->getValue($job),
                'data' => $ref->getProperty('data')->getValue($job),
            ];
        }

        return $out;
    }
}
