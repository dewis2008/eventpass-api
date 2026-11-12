<?php

namespace App\Services;

use App\Models\Event;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EventUpdateService
{
    public function update(Event $event, array $data): Event
    {
        return DB::transaction(function () use ($event, $data) {
            $lockedEvent = Event::query()
                ->lockForUpdate()
                ->findOrFail($event->id);

            if (array_key_exists('capacity', $data)) {
                $allocated = $lockedEvent->ticketTypes()
                    ->sum('quantity');

                if ($data['capacity'] < $allocated) {
                    throw ValidationException::withMessages([
                        'capacity' => [
                            'Event capacity cannot be lower than the allocated tickets.',
                        ],
                    ]);
                }

            }
            $lockedEvent->update($data);

            return $lockedEvent;
        }, 3);
    }
}
