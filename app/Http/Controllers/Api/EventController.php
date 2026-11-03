<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreEventRequest;
use App\Http\Requests\UpdateEventRequest;
use App\Models\Event;
use Illuminate\Http\JsonResponse;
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
}
