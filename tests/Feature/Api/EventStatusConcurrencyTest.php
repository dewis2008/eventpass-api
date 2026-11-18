<?php

namespace Tests\Feature\Api;

use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class EventStatusConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    public static function requestOrders(): array
    {
        return [
            'publish first' => ['publish', 'cancel', 200],
            'cancel first' => ['cancel', 'publish', 409],
        ];
    }

    #[DataProvider('requestOrders')]
    public function test_concurrent_status_changes_end_cancelled(string $first, string $second, int $secondStatus): void
    {
        if (!in_array(DB::getDriverName(), ['mysql', 'pgsql'], true)) {
            $this->markTestSkipped('A database with row-level locks is required.');
        }

        $owner = User::factory()
            ->create();
        $event = Event::factory()
            ->create(['user_id' => $owner->id, 'status' => EventStatus::Draft]);
        Sanctum::actingAs($owner);
        $marker = tempnam(sys_get_temp_dir(), 'event-lock-');
        unlink($marker);
        $process = new Process([
            PHP_BINARY, base_path('tests/Fixtures/event-status-request.php'), (string) $owner->id, (string) $event->id,
            $second, $marker,
        ], base_path(), ['APP_ENV' => 'testing']);
        $started = false;

        try {
            DB::listen(function (QueryExecuted $query) use (&$started, $process, $marker) {
                if ($started || !str_contains(strtolower($query->sql), 'for update')) {
                    return;
                }

                $started = true;
                $process->start();
                $deadline = microtime(true) + 10;
                while (!file_exists($marker) && $process->isRunning() && microtime(true) < $deadline) {
                    usleep(10000);
                }
                $this->assertFileExists($marker, $process->getErrorOutput());
                usleep(100000);
                $this->assertTrue($process->isRunning(), 'Second request did not wait for the row lock.');
            });

            $this->patchJson("/api/events/{$event->id}/{$first}")
                ->assertOk();
            $this->assertTrue($started, 'First request did not acquire a row lock.');
            $process->wait();
            $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
            $this->assertSame((string) $secondStatus, $process->getOutput());
            $this->assertDatabaseHas('events', ['id' => $event->id, 'status' => EventStatus::Cancelled->value]);
        } finally {
            $process->stop();
            if (file_exists($marker)) {
                unlink($marker);
            }
        }
    }
}
