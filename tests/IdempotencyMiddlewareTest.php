<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use MohmadDev\Idempotency\Http\Middleware\EnsureIdempotency;

beforeEach(function (): void {
    $this->calls = 0;

    Route::middleware(EnsureIdempotency::class)->group(function (): void {
        Route::get('/orders', function () {
            $this->calls++;

            return response()->json(['calls' => $this->calls]);
        });

        Route::post('/orders', function (Request $request) {
            $this->calls++;

            return response()->json([
                'calls' => $this->calls,
                'amount' => $request->input('amount'),
            ], 201, ['X-Order-Source' => 'api']);
        });

        Route::post('/orders-fail', function () {
            $this->calls++;

            return response()->json(['error' => 'upstream down', 'calls' => $this->calls], 500);
        });
    });
});

it('passes safe GET requests through without caching', function (): void {
    $this->getJson('/orders', ['Idempotency-Key' => 'k-get-1'])->assertOk()->assertJsonPath('calls', 1);
    $this->getJson('/orders', ['Idempotency-Key' => 'k-get-1'])->assertOk()->assertJsonPath('calls', 2);
});

it('replays exact response and prevents duplicate execution for matching Idempotency-Key', function (): void {
    $first = $this->postJson('/orders', ['amount' => 100], ['Idempotency-Key' => 'key-100']);
    $first->assertCreated()
        ->assertJsonPath('calls', 1)
        ->assertHeader('X-Order-Source', 'api')
        ->assertHeaderMissing('Idempotency-Replayed');

    $second = $this->postJson('/orders', ['amount' => 100], ['Idempotency-Key' => 'key-100']);
    $second->assertCreated()
        ->assertJsonPath('calls', 1)
        ->assertHeader('X-Order-Source', 'api')
        ->assertHeader('Idempotency-Replayed', 'true');

    expect($this->calls)->toBe(1);
});

it('rejects reusing an Idempotency-Key with a different payload', function (): void {
    $this->postJson('/orders', ['amount' => 100], ['Idempotency-Key' => 'key-diff'])->assertCreated();

    $conflict = $this->postJson('/orders', ['amount' => 250], ['Idempotency-Key' => 'key-diff']);
    $conflict->assertStatus(422)
        ->assertJsonPath('message', 'Idempotency-Key already used with a different request payload.');
});

it('returns 400 when require_key is enabled and header is missing', function (): void {
    config(['idempotency.require_key' => true]);

    $this->postJson('/orders', ['amount' => 50])->assertStatus(400);
});

it('returns 409 when an identical request is currently in flight', function (): void {
    $fingerprintScope = hash('sha256', 'POST|orders|guest');
    $lock = Cache::store()->lock("laravel_idempotency:lock:{$fingerprintScope}:in-flight", 30);
    $lock->get();

    try {
        $this->postJson('/orders', ['amount' => 50], ['Idempotency-Key' => 'in-flight'])
            ->assertStatus(409);
    } finally {
        $lock->release();
    }
});

it('does not cache 5xx responses so failed requests can be retried', function (): void {
    $this->postJson('/orders-fail', ['amount' => 50], ['Idempotency-Key' => 'retry-500'])
        ->assertStatus(500)
        ->assertJsonPath('calls', 1);

    $this->postJson('/orders-fail', ['amount' => 50], ['Idempotency-Key' => 'retry-500'])
        ->assertStatus(500)
        ->assertJsonPath('calls', 2);
});
