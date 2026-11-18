<?php

namespace Tests\Feature\Api;

use App\Models\Event;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class EventCapacityConcurrencyTest extends TestCase
{
    use DatabaseMigrations {
        runDatabaseMigrations as migrateDatabase;
    }

    public function runDatabaseMigrations(): void
    {
        if (getenv('TEST_TOKEN') !== false || in_array('--parallel', $_SERVER['argv'] ?? [], true)) {
            $this->markTestSkipped('Concurrency tests cannot run in parallel.');
        }

        if (DB::getDriverName() !== 'mysql' || DB::connection()
                ->getDatabaseName() !== 'eventpass_test') {
            $this->markTestSkipped('Concurrency tests require the dedicated MySQL eventpass_test database.');
        }

        $this->migrateDatabase();
    }

    public function test_ticket_type_creation_completes_before_capacity_reduction(): void
    {
        $owner = User::factory()
            ->create();
        $event = Event::factory()
            ->create(['user_id' => $owner->id, 'capacity' => 100]);
        TicketType::factory()
            ->count(2)
            ->create(['event_id' => $event->id, 'quantity' => 40]);
        Sanctum::actingAs($owner);

        $marker = tempnam(sys_get_temp_dir(), 'capacity-lock-');
        unlink($marker);
        $connection = DB::connection()
            ->getConfig();
        $process = new Process([
            PHP_BINARY, base_path('tests/Fixtures/event-capacity-request.php'), (string) $owner->id,
            (string) $event->id, $marker,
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
                $this->assertTrue($process->isRunning(), 'Capacity update did not wait for the event row lock.');
                $this->assertSame('', $process->getOutput(),
                    'Capacity update responded before ticket creation committed.');
            });

            $this->postJson("/api/events/{$event->id}/ticket-types", [
                'name' => 'VIP',
                'price_cents' => 8000,
                'quantity' => 20,
            ])
                ->assertCreated();
            $this->assertTrue($started, 'Ticket creation did not acquire the event row lock.');
            $process->wait();
            $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
            $this->assertSame('422', $process->getOutput());
            $this->assertDatabaseHas('events', ['id' => $event->id, 'capacity' => 100]);
            $this->assertSame(100, (int) $event->ticketTypes()
                ->sum('quantity'));
            $this->assertDatabaseHas('ticket_types', [
                'event_id' => $event->id,
                'name' => 'VIP',
                'quantity' => 20,
            ]);
            $this->assertDatabaseCount('ticket_types', 3);
        } finally {
            $process->stop();
            if (file_exists($marker)) {
                unlink($marker);
            }
        }
    }

    public function test_capacity_reduction_completes_before_ticket_type_creation(): void
    {
        $owner = User::factory()
            ->create();
        $event = Event::factory()
            ->create(['user_id' => $owner->id, 'capacity' => 100]);
        TicketType::factory()
            ->count(2)
            ->create(['event_id' => $event->id, 'quantity' => 40]);
        Sanctum::actingAs($owner);

        $marker = tempnam(sys_get_temp_dir(), 'capacity-lock-');
        unlink($marker);
        $connection = DB::connection()
            ->getConfig();
        $process = new Process([
            PHP_BINARY, base_path('tests/Fixtures/event-capacity-request.php'), (string) $owner->id,
            (string) $event->id, $marker, 'ticket-type',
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
                $this->assertTrue($process->isRunning(), 'Ticket creation did not wait for the event row lock.');
                $this->assertSame('', $process->getOutput(),
                    'Ticket creation responded before the capacity update committed.');
            });

            $this->patchJson("/api/events/{$event->id}", ['capacity' => 90])
                ->assertOk();
            $this->assertTrue($started, 'Capacity update did not acquire the event row lock.');
            $process->wait();
            $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
            $this->assertSame('422', $process->getOutput());
            $this->assertDatabaseHas('events', ['id' => $event->id, 'capacity' => 90]);
            $this->assertSame(80, (int) $event->ticketTypes()
                ->sum('quantity'));
            $this->assertDatabaseMissing('ticket_types', ['event_id' => $event->id, 'name' => 'VIP']);
            $this->assertDatabaseCount('ticket_types', 2);
        } finally {
            $process->stop();
            if (file_exists($marker)) {
                unlink($marker);
            }
        }
    }
}
