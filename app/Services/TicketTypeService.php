<?php

namespace App\Services;

use App\Models\Event;
use App\Models\TicketType;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TicketTypeService
{
    public function create(Event $event, array $data): TicketType
    {
        return DB::transaction(function () use ($data, $event) {

            $lockedEvent = Event::query()
                ->lockForUpdate()
                ->findOrFail($event->id);

            $allocated = $lockedEvent->ticketTypes()
                ->sum('quantity');

            if ($allocated + $data['quantity'] > $lockedEvent->capacity) {
                throw ValidationException::withMessages([
                    'quantity' => ['Ticket quantity exceeds event capacity.'],
                ]);
            }

            return $lockedEvent->ticketTypes()
                ->create($data);

        }, 3);
    }
}
