<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Booking Cancellation</title>
</head>
<body>
<h1>Booking cancelled</h1>

<p>Your booking has been cancelled.</p>

<p>Booking ID: {{ $booking->id }}</p>
<p>Quantity: {{ $booking->quantity }}</p>
<p>Status: {{ $booking->status->value }}</p>

<p>EventPass Team</p>
</body>
</html>
