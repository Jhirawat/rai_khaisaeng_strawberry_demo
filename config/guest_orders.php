<?php

// Limits for people who order or track without an account. Members are not affected.
return [
    'orders_per_phone_per_day' => 3,
    'orders_per_device_per_day' => 5,
    // Backstop for someone who clears cookies. Kept higher: one mobile network address can serve many customers.
    'orders_per_ip_per_hour' => 30,

    'track_attempts_per_ip' => 10,
    'track_attempts_per_order' => 5,
    'track_window_minutes' => 15,
];
