<?php

namespace Tests\Feature\Services;

use App\Enums\BookingStatus;
use App\Models\Event;
use App\Models\TicketType;
use App\Models\User;
use App\Services\BookingService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BookingConfirmationQueueTest extends TestCase
{
    use DatabaseMigrations {
        runDatabaseMigrations as migrateDatabase;
    }

    public function runDatabaseMigrations(): void
    {
        if (
            getenv('TEST_TOKEN') !== false ||
            in_array('--parallel', $_SERVER['argv'] ?? [], true)
        ) {
            $this->markTestSkipped(
                'Do not run these tests in parallel.'
            );
        }

        if (
            DB::getDriverName() !== 'mysql' ||
            DB::connection()
                ->getDatabaseName() !== 'eventpass_test'
        ) {
            $this->markTestSkipped(
                'Dedicated eventpass_test MySQL database required.'
            );
        }

        $this->migrateDatabase();
    }

    public function test_listener_is_queued_only_after_commit(): void
    {
        config()->set('queue.default', 'database');
        config()->set(
            'queue.connections.database.connection',
            DB::getDefaultConnection()
        );
        config()->set(
            'queue.connections.database.after_commit',
            false
        );

        $user = User::factory()
            ->create();

        $ticketType = TicketType::factory()
            ->for(
                Event::factory()
                    ->published()
                    ->state(['capacity' => 10])
            )
            ->create(['quantity' => 10]);

        $data = [
            'customer_email' => $user->email,
            'quantity' => 2,
        ];

        $this->assertDatabaseCount('jobs', 0);

        DB::beginTransaction();

        try {
            $booking = app(BookingService::class)->create(
                $ticketType,
                $user,
                $data
            );

            $this->assertDatabaseCount('jobs', 0);

            DB::commit();

            $this->assertDatabaseCount('jobs', 1);

            $this->assertDatabaseHas('bookings', [
                'id' => $booking->id,
                'status' => BookingStatus::Confirmed->value,
            ]);
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        }
    }

    public function test_listener_is_not_queued_after_rollback(): void
    {
        config()->set('queue.default', 'database');
        config()->set(
            'queue.connections.database.connection',
            DB::getDefaultConnection()
        );
        config()->set(
            'queue.connections.database.after_commit',
            false
        );

        $user = User::factory()
            ->create();

        $ticketType = TicketType::factory()
            ->for(
                Event::factory()
                    ->published()
                    ->state(['capacity' => 10])
            )
            ->create(['quantity' => 10]);

        $data = [
            'customer_email' => $user->email,
            'quantity' => 2,
        ];

        $this->assertDatabaseCount('jobs', 0);

        DB::beginTransaction();

        try {
            app(BookingService::class)->create(
                $ticketType,
                $user,
                $data
            );

            $this->assertDatabaseCount('jobs', 0);

            DB::rollBack();

            $this->assertDatabaseCount('jobs', 0);
            $this->assertDatabaseCount('bookings', 0);

        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        }
    }
}
