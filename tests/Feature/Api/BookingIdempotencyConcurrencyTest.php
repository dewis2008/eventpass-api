<?php

namespace Tests\Feature\Api;

use App\Enums\BookingStatus;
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

    public static function concurrentRequests(): array
    {
        return [
            'same payload after commit' => [2, 201],
            'different quantity after commit' => [3, 409],
        ];
    }

    public function runDatabaseMigrations(): void
    {
        if (
            getenv('TEST_TOKEN') !== false ||
            in_array('--parallel', $_SERVER['argv'] ?? [], true)
        ) {
            $this->markTestSkipped(
                'Concurrency tests cannot run in parallel.'
            );
        }

        if (
            DB::getDriverName() !== 'mysql' ||
            DB::connection()
                ->getDatabaseName() !== 'eventpass_test'
        ) {
            $this->markTestSkipped(
                'This test requires the dedicated MySQL eventpass_test database.'
            );
        }

        $this->migrateDatabase();
    }

    #[DataProvider('concurrentRequests')]
    public function test_concurrent_requests_with_the_same_key(
        int $secondQuantity,
        int $expectedStatus
    ): void {
        $this->runConcurrencyScenario(
            secondQuantity: $secondQuantity,
            expectedStatus: $expectedStatus,
            rollbackFirst: false
        );
    }

    private function runConcurrencyScenario(
        int $secondQuantity,
        int $expectedStatus,
        bool $rollbackFirst
    ): void {
        $customer = User::factory()
            ->create();

        $event = Event::factory()
            ->create([
                'status' => EventStatus::Published,
                'capacity' => 10,
            ]);

        $ticketType = TicketType::factory()
            ->create([
                'event_id' => $event->id,
                'quantity' => 10,
            ]);

        $data = [
            'customer_email' => $customer->email,
            'quantity' => 2,
        ];

        $key = 'race-key-123';

        $marker = tempnam(
            sys_get_temp_dir(),
            'booking-idempotency-'
        );

        if ($marker === false) {
            $this->fail('Could not create temporary marker file.');
        }

        $connection = DB::connection()
            ->getConfig();

        $process = new Process([
            PHP_BINARY,
            base_path('tests/Fixtures/booking-request.php'),
            (string) $customer->id,
            (string) $event->id,
            (string) $ticketType->id,
            $marker,
            $key,
            (string) $secondQuantity,
        ], base_path(), [
            'APP_ENV' => 'testing',
            'DB_URL' => '',
            'DB_CONNECTION' => DB::getDefaultConnection(),
            'DB_HOST' => $connection['host'],
            'DB_PORT' => (string) $connection['port'],
            'DB_DATABASE' => $connection['database'],
            'DB_USERNAME' => $connection['username'],
            'DB_PASSWORD' => $connection['password'],
            'DB_SOCKET' => $connection['unix_socket'] ?? '',
        ]);

        $process->setTimeout(15);

        try {
            DB::beginTransaction();

            $firstBooking = app(
                BookingIdempotencyService::class
            )->create(
                $ticketType,
                $customer,
                $data,
                $key
            );

            $process->start();

            $deadline = microtime(true) + 10;
            $insertObserved = false;

            while (
                $process->isRunning() &&
                microtime(true) < $deadline
            ) {
                $content = trim(
                    (string) file_get_contents($marker)
                );

                $connectionId = ctype_digit($content)
                    ? (int) $content
                    : 0;

                if ($connectionId !== 0) {
                    $insertObserved = collect(
                        DB::select('SHOW FULL PROCESSLIST')
                    )->contains(
                        fn($thread) => (int) $thread->Id === $connectionId
                            && str_starts_with(
                                strtolower((string) ($thread->Info ?? '')),
                                'insert into `booking_idempotency_keys`'
                            )
                    );

                    if ($insertObserved) {
                        break;
                    }
                }

                usleep(10_000);
            }

            $this->assertTrue(
                $insertObserved,
                'The second process was not observed executing the key INSERT. '
                .$process->getOutput()
                .$process->getErrorOutput()
            );

            $this->assertTrue(
                $process->isRunning(),
                'The second process finished before the first transaction ended.'
            );

            $this->assertSame('', $process->getOutput());

            if ($rollbackFirst) {
                DB::rollBack();
            } else {
                DB::commit();
            }

            $process->wait();

            $this->assertTrue(
                $process->isSuccessful(),
                $process->getErrorOutput()
            );

            $response = json_decode(
                $process->getOutput(),
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            $this->assertSame(
                $expectedStatus,
                $response['status'] ?? null,
                $process->getOutput()
            );

            $this->assertDatabaseCount('bookings', 1);

            $this->assertDatabaseCount(
                'booking_idempotency_keys',
                1
            );

            if ($rollbackFirst) {
                $bookingId = $response['body']['booking']['id'] ?? null;

                $this->assertNotNull($bookingId);
            } else {
                $bookingId = $firstBooking->id;

                if ($expectedStatus === 201) {
                    $this->assertSame(
                        $bookingId,
                        $response['body']['booking']['id'] ?? null
                    );
                } else {
                    $this->assertArrayNotHasKey(
                        'booking',
                        $response['body']
                    );

                    $this->assertSame(
                        'Idempotency-Key already used with different request data.',
                        $response['body']['message'] ?? null
                    );
                }
            }

            $this->assertDatabaseHas(
                'booking_idempotency_keys',
                [
                    'user_id' => $customer->id,
                    'key' => $key,
                    'booking_id' => $bookingId,
                ]
            );

            $this->assertDatabaseHas('bookings', [
                'id' => $bookingId,
                'user_id' => $customer->id,
                'ticket_type_id' => $ticketType->id,
                'quantity' => 2,
                'status' => BookingStatus::Confirmed->value,
            ]);
        } finally {
            try {
                if (DB::transactionLevel() > 0) {
                    DB::rollBack();
                }
            } finally {
                if ($process->isRunning()) {
                    $process->stop();
                }

                if (is_file($marker)) {
                    unlink($marker);
                }
            }
        }
    }

    public function test_second_request_creates_booking_when_first_transaction_rolls_back(): void
    {
        $this->runConcurrencyScenario(
            secondQuantity: 2,
            expectedStatus: 201,
            rollbackFirst: true
        );
    }
}
