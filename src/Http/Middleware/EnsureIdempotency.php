<?php

declare(strict_types=1);

namespace MohmadDev\Idempotency\Http\Middleware;

use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class EnsureIdempotency
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var array<int, string> $methods */
        $methods = array_map('strtoupper', (array) config('idempotency.methods', ['POST', 'PUT', 'PATCH', 'DELETE']));
        $method = strtoupper($request->method());

        if (! in_array($method, $methods, true)) {
            return $next($request);
        }

        $headerName = (string) config('idempotency.header', 'Idempotency-Key');
        $key = trim((string) $request->header($headerName, ''));

        if ($key === '') {
            if ((bool) config('idempotency.require_key', false)) {
                return response()->json([
                    'message' => "Missing required {$headerName} header.",
                ], 400);
            }

            return $next($request);
        }

        $prefix = (string) config('idempotency.cache_prefix', 'laravel_idempotency:');
        $scope = $this->scopeKey($request, $method);
        $recordKey = "{$prefix}record:{$scope}:{$key}";
        $lockKey = "{$prefix}lock:{$scope}:{$key}";
        $fingerprint = $this->payloadFingerprint($request);

        /** @var CacheRepository $cache */
        $cache = Cache::store();

        $cached = $cache->get($recordKey);
        if (is_array($cached)) {
            return $this->replayOrReject($cached, $fingerprint);
        }

        $lockSeconds = max(1, (int) config('idempotency.lock_seconds', 30));
        $lock = $cache->lock($lockKey, $lockSeconds);

        if (! $lock->get()) {
            return response()->json([
                'message' => 'A request with this Idempotency-Key is currently being processed.',
            ], 409);
        }

        try {
            // Re-check after acquiring lock in case another worker just finished
            $cached = $cache->get($recordKey);
            if (is_array($cached)) {
                return $this->replayOrReject($cached, $fingerprint);
            }

            /** @var Response $response */
            $response = $next($request);

            if ($response->getStatusCode() < 500) {
                $ttl = max(1, (int) config('idempotency.ttl_seconds', 86400));
                $cache->put($recordKey, [
                    'fingerprint' => $fingerprint,
                    'status' => $response->getStatusCode(),
                    'body' => (string) $response->getContent(),
                    'headers' => $this->extractCacheableHeaders($response),
                ], $ttl);
            }

            return $response;
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  array<string, mixed>  $cached
     */
    private function replayOrReject(array $cached, string $fingerprint): Response
    {
        if (! hash_equals((string) ($cached['fingerprint'] ?? ''), $fingerprint)) {
            return response()->json([
                'message' => 'Idempotency-Key already used with a different request payload.',
            ], 422);
        }

        $replayHeader = (string) config('idempotency.replay_header', 'Idempotency-Replayed');
        /** @var array<string, string|array<int, string|null>> $headers */
        $headers = is_array($cached['headers'] ?? null) ? $cached['headers'] : [];
        $headers[$replayHeader] = 'true';

        return new Response(
            (string) ($cached['body'] ?? ''),
            (int) ($cached['status'] ?? 200),
            $headers,
        );
    }

    private function scopeKey(Request $request, string $method): string
    {
        $userId = $request->user()?->getAuthIdentifier() ?? 'guest';

        return hash('sha256', $method . '|' . ltrim($request->path(), '/') . '|' . (string) $userId);
    }

    private function payloadFingerprint(Request $request): string
    {
        $raw = (string) $request->getContent();
        if ($raw === '' && $request->all() !== []) {
            $raw = (string) json_encode($request->all());
        }

        return hash('sha256', $raw);
    }

    /**
     * @return array<string, string>
     */
    private function extractCacheableHeaders(Response $response): array
    {
        $headers = [];
        foreach ($response->headers->allPreserveCaseWithoutCookies() as $name => $values) {
            if (isset($values[0])) {
                $headers[$name] = (string) $values[0];
            }
        }

        return $headers;
    }
}
