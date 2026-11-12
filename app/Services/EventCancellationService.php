<?php

namespace App\Services;

use App\Enums\EventStatus;
use App\Exceptions\EventAlreadyCancelledException;
use App\Models\Booking;
use App\Models\Event;
use Illuminate\Support\Facades\DB;

class EventCancellationService
{
    public function cancel(Event $event): Event
    {
        return DB::transaction(function () use ($event) {
            $lockedEvent = Event::query()
                ->lockForUpdate()
                ->findOrFail($event->id);

            if ($lockedEvent->status === EventStatus::Cancelled) {
                throw new EventAlreadyCancelledException;
            }

            $lockedEvent->status = EventStatus::Cancelled;
            $lockedEvent->save();

            Booking::query()
                ->whereHas('ticketType', function ($query) use ($lockedEvent) {
                    $query->where('event_id', $lockedEvent->id);
                })
                ->where('status', 'confirmed')
                ->update(['status' => 'cancelled']);

            return $lockedEvent;
        }, 3);
    }
}
