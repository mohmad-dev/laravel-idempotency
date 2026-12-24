# Laravel Idempotency

[![Tests](https://img.shields.io/github/actions/workflow/status/mohmad-dev/laravel-idempotency/tests.yml?branch=main&label=tests&style=flat-square)](https://github.com/mohmad-dev/laravel-idempotency/actions)
[![License](https://img.shields.io/packagist/l/mohmad-dev/laravel-idempotency.svg?style=flat-square)](LICENSE)

Production-ready **IETF `Idempotency-Key`** middleware for **Laravel 10, 11, and 12** — prevents duplicate payments, double-created orders, and race conditions on mobile/API retries.

## Features

- Replays exact HTTP status, headers, and body with `Idempotency-Replayed: true`
- Rejects reusing the same key with a different request payload (`422`)
- Concurrent request lock protection (`409 Conflict` while in-flight)
- Never caches `5xx` responses so upstream failures can be retried safely
- Scoped per HTTP method, path, and authenticated user

## Installation

```bash
composer require mohmad-dev/laravel-idempotency
php artisan vendor:publish --tag=idempotency-config
```

## Usage

```php
Route::post('/checkout', CheckoutController::class)->middleware('idempotent');
```

## Testing

```bash
composer test
```

## License

MIT © [mohmad-dev](https://github.com/mohmad-dev)
