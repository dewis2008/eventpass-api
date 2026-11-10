<?php

use App\Models\User;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

require __DIR__ . '/../../vendor/autoload.php';
$app = require __DIR__ . '/../../bootstrap/app.php';
$app->make(ConsoleKernel::class)
    ->bootstrap();
$customer = User::findOrFail($argv[1]);
Sanctum::actingAs($customer);

DB::connection()
    ->beforeExecuting(function ($query, $bindings) use ($argv) {
        if (str_contains(strtolower($query), 'for update')
            && preg_match('/\bfrom\s+[`"\[]?events[`"\]]?\b/i', $query)
            && in_array((string)$argv[2], array_map('strval', $bindings), true)) {
            touch($argv[4]);
        }
    });

$kernel = $app->make(HttpKernel::class);
$request = Request::create("/api/ticket-types/{$argv[3]}/bookings", 'POST', [
    'customer_email' => $customer->email,
    'quantity' => 2,
], server: ['HTTP_ACCEPT' => 'application/json']);
$response = $kernel->handle($request);
echo $response->getStatusCode();
$kernel->terminate($request, $response);
