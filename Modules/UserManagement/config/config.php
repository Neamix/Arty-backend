<?php

return [
    'name' => 'UserManagement',

    'otp' => [
        'expire_minutes' => (int) env('OTP_EXPIRE_MINUTES', 10),
        'max_attempts' => (int) env('OTP_MAX_ATTEMPTS', 5),
    ],
];
