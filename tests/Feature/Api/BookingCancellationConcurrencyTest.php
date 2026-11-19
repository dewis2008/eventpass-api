<?php

namespace Tests\Feature\Api;

use App\Enums\BookingStatus;
use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class BookingCancellationConcurrencyTest extends TestCase
{
    use DatabaseMigrations {
        runDatabaseMigrations as migrateDatabase;
    }

    public function runDatabaseMigrations(): void
    {
        if (getenv('TEST_TOKEN') !== false || in_array('--parallel', $_SERVER['argv'] ?? [], true)) {
            $this->markTestSkipped('Concurrency tests cannot run in parallel.');
        }

        if (DB::connection()
                ->getDatabaseName() !== 'eventpass_test') {
            $this->markTestSkipped('Concurrency tests require the dedicated eventpass_test database.');
        }

        if (!in_array(DB::getDriverName(), ['mysql', 'pgsql'], true)) {
            $this->markTestSkipped('A database with row-level locks is required.');
        }

        $this->migrateDatabase();
    }

    public function test_booking_completes_before_event_cancellation(): void
    {
        $owner = User::factory()
            ->create();
        $customer = User::factory()
            ->create();
        $event = Event::factory()
            ->create(['user_id' => $owner->id, 'status' => EventStatus::Published, 'capacity' => 100]);
        $ticketType = TicketType::factory()
            ->create(['event_id' => $event->id, 'quantity' => 100]);
        Sanctum::actingAs($customer);

        $marker = tempnam(sys_get_temp_dir(), 'booking-lock-');
        unlink($marker);
        $connection = DB::connection()
            ->getConfig();
        $process = new Process([
            PHP_BINARY, base_path('tests/Fixtures/event-status-request.php'), (string) $owner->id, (string) $event->id,
            'cancel', $marker,
        ], base_path(), [
            'APP_ENV' => 'testing',
            'DB_URL' => '',
            'DB_CONNECTION' => DB::getDefaultConnection(),
            'DB_HOST' => $connection['host'],
            'DB_PORT' => (string) $connection['port'],
            'DB_DATABASE' => $connection['database'],
            'DB_USERNAME' => $connection['username'],
            'DB_PASSWORD' => $connection['password'],
        ]);
        $started = false;

        try {
            DB::listen(function (QueryExecuted $query) use (&$started, $process, $marker, $event) {
                if ($started || !str_contains(strtolower($query->sql), 'for update')
                    || !preg_match('/\bfrom\s+[`"\[]?events[`"\]]?\b/i', $query->sql)
                    || !in_array((string) $event->id, array_map('strval', $query->bindings), true)) {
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
                $this->assertTrue($process->isRunning(), 'Cancellation did not wait for the event row lock.');
            });

            $response = $this->postJson("/api/ticket-types/{$ticketType->id}/bookings", [
                'customer_email' => $customer->email,
                'quantity' => 2,
            ]);
            $response->assertCreated();
            $this->assertTrue($started, 'Booking did not acquire the event row lock.');
            $process->wait();
            $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
            $this->assertSame('200', $process->getOutput());
            $this->assertDatabaseHas('events', ['id' => $event->id, 'status' => EventStatus::Cancelled->value]);
            $this->assertDatabaseHas('bookings',
                ['ticket_type_id' => $ticketType->id, 'quantity' => 2, 'status' => BookingStatus::Cancelled->value]);
        } finally {
            $process->stop();
            if (file_exists($marker)) {
                unlink($marker);
            }
        }
    }

    public function test_event_cancellation_completes_before_booking(): void
    {
        $owner = User::factory()
            ->create();
        $customer = User::factory()
            ->create();
        $event = Event::factory()
            ->create(['user_id' => $owner->id, 'status' => EventStatus::Published, 'capacity' => 100]);
        $ticketType = TicketType::factory()
            ->create(['event_id' => $event->id, 'quantity' => 100]);
        Sanctum::actingAs($owner);

        $marker = tempnam(sys_get_temp_dir(), 'cancel-lock-');
        unlink($marker);
        $connection = DB::connection()
            ->getConfig();
        $process = new Process([
            PHP_BINARY, base_path('tests/Fixtures/booking-request.php'), (string) $customer->id, (string) $event->id,
            (string) $ticketType->id, $marker,
        ], base_path(), [
            'APP_ENV' => 'testing',
            'DB_URL' => '',
            'DB_CONNECTION' => DB::getDefaultConnection(),
            'DB_HOST' => $connection['host'],
            'DB_PORT' => (string) $connection['port'],
            'DB_DATABASE' => $connection['database'],
            'DB_USERNAME' => $connection['username'],
            'DB_PASSWORD' => $connection['password'],
        ]);
        $started = false;

        try {
            DB::listen(function (QueryExecuted $query) use (&$started, $process, $marker, $event) {
                if ($started || !str_contains(strtolower($query->sql), 'for update')
                    || !preg_match('/\bfrom\s+[`"\[]?events[`"\]]?\b/i', $query->sql)
                    || !in_array((string) $event->id, array_map('strval', $query->bindings), true)) {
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
                $this->assertTrue($process->isRunning(), 'Booking did not wait for the event row lock.');
                $this->assertSame('', $process->getOutput(), 'Booking responded before cancellation committed.');
            });

            $this->patchJson("/api/events/{$event->id}/cancel")
                ->assertOk();
            $this->assertTrue($started, 'Cancellation did not acquire the event row lock.');
            $process->wait();
            $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
            $this->assertSame('409', $process->getOutput());
            $this->assertDatabaseHas('events', ['id' => $event->id, 'status' => EventStatus::Cancelled->value]);
            $this->assertDatabaseCount('bookings', 0);
        } finally {
            $process->stop();
            if (file_exists($marker)) {
                unlink($marker);
            }
        }
    }

    public function test_booking_is_rejected_after_event_is_cancelled(): void
    {
        $owner = User::factory()
            ->create();
        $otherUser = User::factory()
            ->create();
        $event = Event::factory()
            ->create([
                'user_id' => $owner->id,
                'status' => EventStatus::Published,
                'capacity' => 100,
            ]);
        $ticketType = TicketType::factory()
            ->create([
                'event_id' => $event->id,
                'quantity' => 100,
            ]);
        Sanctum::actingAs($owner);
        $response = $this->patchJson("api/events/{$event->id}/cancel");
        $response->assertOk();

        Sanctum::actingAs($otherUser);
        $response = $this->postJson("/api/ticket-types/{$ticketType->id}/bookings", [
            'customer_email' => $otherUser->email,
            'quantity' => 2,
        ]);
        $response->assertConflict();

        $this->assertDatabaseCount('bookings', 0);

        $this->assertDatabaseHas('events', [
            'id' => $event->id,
            'status' => EventStatus::Cancelled->value,
        ]);
    }
}
