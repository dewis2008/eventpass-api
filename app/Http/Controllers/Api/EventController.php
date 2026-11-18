<?php

namespace App\Http\Controllers\Api;

use App\Enums\EventStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreEventRequest;
use App\Http\Requests\UpdateEventRequest;
use App\Http\Resources\EventResource;
use App\Models\Event;
use App\Services\EventCancellationService;
use App\Services\EventUpdateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class EventController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(): JsonResponse
    {
        $events = Event::query()
            ->orderBy('id')
            ->get();

        return response()
            ->json(['events' => EventResource::collection($events)])
            ->setStatusCode(200);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreEventRequest $request): JsonResponse
    {
        $data = $request->validated();
        $event = $request->user()
            ->events()
            ->create($data);

        return response()
            ->json(['event' => $event])
            ->setStatusCode(201);
    }

    /**
     * Display the specified resource.
     */
    public function show(Event $event): JsonResponse
    {
        return response()
            ->json(['event' => new EventResource($event)])
            ->setStatusCode(200);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(
        UpdateEventRequest $request,
        Event $event,
        EventUpdateService $eventUpdateService
    ): JsonResponse {
        Gate::authorize('update', $event);
        $data = $request->validated();

        $updatedEvent = $eventUpdateService->update($event, $data);

        return response()
            ->json(['event' => $updatedEvent])
            ->setStatusCode(200);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Event $event): JsonResponse
    {
        Gate::authorize('delete', $event);
        $event->delete();

        return response()
            ->json(['event' => $event])
            ->setStatusCode(200);
    }

    public function publish(Event $event): JsonResponse
    {
        Gate::authorize('update', $event);

        return DB::transaction(function () use ($event) {
            $lockedEvent = Event::query()
                ->lockForUpdate()
                ->findOrFail($event->id);

            if ($lockedEvent->status !== EventStatus::Draft) {
                abort(409, 'Event cannot be published.');
            }

            $lockedEvent->status = EventStatus::Published;
            $lockedEvent->save();

            return response()
                ->json(['event' => $lockedEvent])
                ->setStatusCode(200);
        }, 3);
    }

    public function cancel(Event $event, EventCancellationService $cancellationService): JsonResponse
    {
        Gate::authorize('update', $event);

        $cancelledEvent = $cancellationService->cancel($event);

        return response()
            ->json(['event' => $cancelledEvent])
            ->setStatusCode(200);
    }
}
