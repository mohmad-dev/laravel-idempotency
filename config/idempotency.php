<?php

return [
    'header' => 'Idempotency-Key',

    'replay_header' => 'Idempotency-Replayed',

    'methods' => ['POST', 'PUT', 'PATCH', 'DELETE'],

    'ttl_seconds' => 86400,

    'lock_seconds' => 30,

    'require_key' => false,

    'cache_prefix' => 'laravel_idempotency:',
];
