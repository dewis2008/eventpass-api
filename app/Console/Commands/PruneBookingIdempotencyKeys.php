<?php

namespace App\Console\Commands;

use App\Models\BookingIdempotencyKey;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('idempotency:prune')]
#[Description('Delete expired completed booking idempotency keys')]
class PruneBookingIdempotencyKeys extends Command
{

    public function handle(): int
    {
        $deleted = BookingIdempotencyKey::query()
            ->whereNotNull('booking_id')
            ->where('updated_at', '<', now()->subHour(24))
            ->delete();

        $this->info('Deleted '.$deleted.' expired idempotency keys');

        return self::SUCCESS;
    }
}
