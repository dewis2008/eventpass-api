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
$customer = User::findOrFail($argv[1]);
Sanctum::actingAs($customer);

$key = $argv[5] ?? null;
$connection = DB::connection();
if ($key !== null) {
    $connectionId = $connection->selectOne('SELECT CONNECTION_ID() AS id')->id;
    $connection->beforeExecuting(function ($query, $bindings) use ($argv, $key, $connectionId) {
        if (str_starts_with(strtolower($query), 'insert into `booking_idempotency_keys`')
            && in_array($key, $bindings, true)) {
            file_put_contents($argv[4], (string) $connectionId);
        }
    });
} else {
    $connection
        ->beforeExecuting(function ($query, $bindings) use ($argv) {
            if (str_contains(strtolower($query), 'for update')
                && preg_match('/\bfrom\s+[`"\[]?events[`"\]]?\b/i', $query)
                && in_array((string) $argv[2], array_map('strval', $bindings), true)) {
                touch($argv[4]);
            }
        });
}

$headers = ['HTTP_ACCEPT' => 'application/json'];
if ($key !== null) {
    $headers['HTTP_IDEMPOTENCY_KEY'] = $key;
}

$kernel = $app->make(HttpKernel::class);
$request = Request::create("/api/ticket-types/{$argv[3]}/bookings", 'POST', [
    'customer_email' => $customer->email,
    'quantity' => (int) ($argv[6] ?? 2),
], server: $headers);
$response = $kernel->handle($request);
echo $key === null ? $response->getStatusCode() : json_encode([
    'status' => $response->getStatusCode(),
    'body' => json_decode($response->getContent(), true),
], JSON_THROW_ON_ERROR);
$kernel->terminate($request, $response);
