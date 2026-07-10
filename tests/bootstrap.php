<?php

/*
 * Container-level env vars (docker-compose "environment:") land in $_SERVER,
 * which Laravel's env() reads before the putenv()/$_ENV values that
 * phpunit.xml <env force="true"> sets — so test overrides silently lose and
 * the suite runs against the real mysql database/queue.
 *
 * PHPUnit applies the <php><env> section before this bootstrap runs, so
 * getenv() already returns the forced test values here. Mirror them into
 * $_SERVER/$_ENV so every adapter Laravel consults agrees.
 */
$testOverriddenEnv = [
    'APP_ENV',
    'APP_MAINTENANCE_DRIVER',
    'BCRYPT_ROUNDS',
    'BROADCAST_CONNECTION',
    'CACHE_STORE',
    'DB_CONNECTION',
    'DB_DATABASE',
    'DB_URL',
    'DB_HOST',
    'DB_PORT',
    'DB_USERNAME',
    'DB_PASSWORD',
    'MAIL_MAILER',
    'QUEUE_CONNECTION',
    'SESSION_DRIVER',
    'PULSE_ENABLED',
    'TELESCOPE_ENABLED',
    'NIGHTWATCH_ENABLED',
];

foreach ($testOverriddenEnv as $name) {
    $value = getenv($name);

    if ($value !== false) {
        $_SERVER[$name] = $_ENV[$name] = $value;
    } else {
        unset($_SERVER[$name], $_ENV[$name]);
    }
}

require __DIR__.'/../vendor/autoload.php';
