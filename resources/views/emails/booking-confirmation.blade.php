<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Booking Confirmation</title>
</head>
<body>
<h1>Booking confirmed!</h1>

<p>Your booking has been successfully created.</p>

<p>Booking ID: {{ $booking->id }}</p>
<p>Quantity: {{ $booking->quantity }}</p>
<p>Price per ticket: {{ number_format($booking->unit_price_cents / 100, 2) }} EUR</p>
<p>Status: {{ $booking->status->value }}</p>

<p>Thank you for using EventPass!</p>
</body>
</html>
