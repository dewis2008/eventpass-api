<?php

namespace App\Http\Controllers\Api;

use App\Enums\EventStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreEventRequest;
use App\Http\Requests\UpdateEventRequest;
use App\Models\Booking;
use App\Models\Event;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class EventController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index() : JsonResponse
    {
        $getEvents = Event::all();
        return response()->json(['events' => $getEvents])->setStatusCode(200);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreEventRequest $request) : JsonResponse
    {
        $data = $request->validated();
        $event = $request->user()->events()->create($data);
        return response()->json(['event' => $event])->setStatusCode(201);
    }

    /**
     * Display the specified resource.
     */
    public function show(Event $event) : JsonResponse
    {
        return response()->json(['event' => $event])->setStatusCode(200);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateEventRequest $request, Event $event) : JsonResponse
    {
        Gate::authorize('update', $event);
        $data = $request->validated();
        $event->update($data);
        return response()->json(['event' => $event])->setStatusCode(200);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Event $event) : JsonResponse
    {
        Gate::authorize('delete', $event);
        $event->delete();
        return response()->json(['event' => $event])->setStatusCode(200);
    }

    public function publish(Event $event): JsonResponse
    {
        Gate::authorize('update', $event);

        return DB::transaction(function () use ($event) {
            $lockedEvent = Event::query()->lockForUpdate()->findOrFail($event->id);

            if ($lockedEvent->status !== EventStatus::Draft) {
                abort(409, 'Event cannot be published.');
            }

            $lockedEvent->status = EventStatus::Published;
            $lockedEvent->save();

            return response()->json(['event' => $lockedEvent])->setStatusCode(200);
        }, 3);
    }

    public function cancel(Event $event): JsonResponse
    {
        Gate::authorize('update', $event);
        return DB::transaction(function () use ($event) {
            $lockedEvent = Event::query()->lockForUpdate()->findOrFail($event->id);
            if($lockedEvent->status === EventStatus::Cancelled) {
                abort(409, 'Event already canceled.');
            }

            $lockedEvent->status = EventStatus::Cancelled;
            $lockedEvent->save();

            Booking::query()->whereHas('ticketType', function ($query) use ($lockedEvent) {
                $query->where('event_id', $lockedEvent->id);
            })->where('status', 'confirmed')->update(['status' => 'cancelled']);

            return response()->json(['event' => $lockedEvent])->setStatusCode(200);
        });

    }
}
