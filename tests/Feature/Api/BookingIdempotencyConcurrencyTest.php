<?php

namespace Tests\Feature\Api;

use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\TicketType;
use App\Models\User;
use App\Services\BookingIdempotencyService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class BookingIdempotencyConcurrencyTest extends TestCase
{
    use DatabaseMigrations {
        runDatabaseMigrations as migrateDatabase;
    }

    public function runDatabaseMigrations(): void
    {
        if (getenv('TEST_TOKEN') !== false || in_array('--parallel', $_SERVER['argv'] ?? [], true)) {
            $this->markTestSkipped('Concurrency tests cannot run in parallel.');
        }

        if (DB::getDriverName() !== 'mysql' || DB::connection()->getDatabaseName() !== 'eventpass_test') {
            $this->markTestSkipped('This test requires the dedicated MySQL eventpass_test database.');
        }

        $this->migrateDatabase();
    }

    public static function concurrentRequests(): array
    {
        return [
            'same payload after commit' => [false, 2, 201],
            'same payload after rollback' => [true, 2, 201],
            'different quantity after commit' => [false, 3, 409],
        ];
    }

    #[DataProvider('concurrentRequests')]
    public function test_concurrent_requests_with_the_same_key(bool $rollback, int $quantity, int $expectedStatus): void
    {
        $customer = User::factory()->create();
        $event = Event::factory()->create(['status' => EventStatus::Published, 'capacity' => 10]);
        $ticketType = TicketType::factory()->create(['event_id' => $event->id, 'quantity' => 10]);
        $data = ['customer_email' => $customer->email, 'quantity' => 2];
        $key = 'race-key-123';

        $marker = tempnam(sys_get_temp_dir(), 'booking-idempotency-');
        $connection = DB::connection()->getConfig();
        $process = new Process([
            PHP_BINARY, base_path('tests/Fixtures/booking-request.php'),
            (string) $customer->id, (string) $event->id, (string) $ticketType->id, $marker, $key, (string) $quantity,
        ], base_path(), [
            'APP_ENV' => 'testing',
            'DB_URL' => '',
            'DB_CONNECTION' => DB::getDefaultConnection(),
            'DB_HOST' => $connection['host'],
            'DB_PORT' => (string) $connection['port'],
            'DB_DATABASE' => $connection['database'],
            'DB_USERNAME' => $connection['username'],
            'DB_PASSWORD' => $connection['password'],
            'DB_SOCKET' => $connection['unix_socket'],
        ]);

        try {
            DB::beginTransaction();
            $firstBooking = app(BookingIdempotencyService::class)->create($ticketType, $customer, $data, $key);
            $process->start();

            $deadline = microtime(true) + 10;
            $waiting = false;
            while ($process->isRunning() && microtime(true) < $deadline) {
                $connectionId = (int) file_get_contents($marker);
                if ($connectionId !== 0) {
                    $waiting = collect(DB::select('SHOW FULL PROCESSLIST'))->contains(
                        fn ($thread) => (int) $thread->Id === $connectionId
                            && str_starts_with(strtolower($thread->Info ?? ''), 'insert into `booking_idempotency_keys`')
                    );
                    if ($waiting) {
                        break;
                    }
                }
                usleep(10000);
            }
            $this->assertTrue($waiting, 'MySQL did not show the second request waiting on the key INSERT. '.$process->getOutput().$process->getErrorOutput());
            $this->assertTrue($process->isRunning());
            $this->assertSame('', $process->getOutput());

            if ($rollback) {
                DB::rollBack();
            } else {
                DB::commit();
            }

            $process->wait();
            $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
            $response = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame($expectedStatus, $response['status'], $process->getOutput());
            if ($rollback) {
                $this->assertDatabaseMissing('bookings', ['id' => $firstBooking->id]);
                $this->assertNotSame($firstBooking->id, $response['body']['booking']['id'] ?? null);
            } elseif ($expectedStatus === 201) {
                $this->assertSame($firstBooking->id, $response['body']['booking']['id'] ?? null);
            }

            $this->assertDatabaseCount('bookings', 1);
            $this->assertDatabaseCount('booking_idempotency_keys', 1);
            $bookingId = $rollback ? ($response['body']['booking']['id'] ?? null) : $firstBooking->id;
            $this->assertNotNull($bookingId);
            $this->assertDatabaseHas('booking_idempotency_keys', [
                'user_id' => $customer->id,
                'key' => $key,
                'booking_id' => $bookingId,
            ]);
            $this->assertDatabaseHas('bookings', [
                'id' => $bookingId,
                'quantity' => 2,
                'status' => 'confirmed',
            ]);
        } finally {
            try {
                if (DB::transactionLevel() > 0) {
                    DB::rollBack();
                }
            } finally {
                $process->stop();
                unlink($marker);
            }
        }
    }
}
