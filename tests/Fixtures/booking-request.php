<?php

use App\Models\User;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';

$app->make(ConsoleKernel::class)
    ->bootstrap();

$customerId = (int) $argv[1];
$eventId = (int) $argv[2];
$ticketTypeId = (int) $argv[3];
$markerPath = $argv[4];
$key = $argv[5] ?? null;
$quantity = (int) ($argv[6] ?? 2);

$customer = User::findOrFail($customerId);

Sanctum::actingAs($customer);

$connection = DB::connection();

if ($key !== null) {
    // Get the MySQL connection ID for the parent test.
    $connectionId = $connection
        ->selectOne('SELECT CONNECTION_ID() AS id')
        ->id;

    // Notify the parent immediately before attempting the key INSERT.
    $connection->beforeExecuting(
        function ($query, $bindings) use (
            $markerPath,
            $key,
            $connectionId
        ) {
            if (
                str_starts_with(
                    strtolower($query),
                    'insert into `booking_idempotency_keys`'
                )
                && in_array($key, $bindings, true)
            ) {
                file_put_contents(
                    $markerPath,
                    (string) $connectionId
                );
            }
        }
    );
} else {
    // Preserve the marker behavior used by older booking
    // concurrency tests that do not use Idempotency-Key.
    $connection->beforeExecuting(
        function ($query, $bindings) use (
            $markerPath,
            $eventId
        ) {
            if (
                str_contains(strtolower($query), 'for update')
                && preg_match(
                    '/\bfrom\s+[`"\[]?events[`"\]]?\b/i',
                    $query
                )
                && in_array(
                    (string) $eventId,
                    array_map('strval', $bindings),
                    true
                )
            ) {
                touch($markerPath);
            }
        }
    );
}

// Construct a JSON API request.
$headers = [
    'HTTP_ACCEPT' => 'application/json',
    'CONTENT_TYPE' => 'application/json',
];

if ($key !== null) {
    $headers['HTTP_IDEMPOTENCY_KEY'] = $key;
}

$payload = [
    'customer_email' => $customer->email,
    'quantity' => $quantity,
];

$request = Request::create(
    "/api/ticket-types/{$ticketTypeId}/bookings",
    'POST',
    server: $headers,
    content: json_encode(
        $payload,
        JSON_THROW_ON_ERROR
    )
);

$kernel = $app->make(HttpKernel::class);

$response = $kernel->handle($request);

// Preserve the old output format when no key was provided.
if ($key === null) {
    echo $response->getStatusCode();
} else {
    echo json_encode([
        'status' => $response->getStatusCode(),
        'body' => json_decode(
            $response->getContent(),
            true
        ),
    ], JSON_THROW_ON_ERROR);
}

$kernel->terminate($request, $response);
