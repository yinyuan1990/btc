<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

class EscrowRateLimit
{
    /**
     * 托管交易 API 限流
     */
    public function handle(Request $request, Closure $next, string $limiterName = 'escrow')
    {
        $key = $this->resolveRequestSignature($request, $limiterName);

        $limits = $this->getLimits($limiterName);

        if (RateLimiter::tooManyAttempts($key, $limits['max_attempts'])) {
            $retryAfter = RateLimiter::availableIn($key);

            return response()->json([
                'code' => 429,
                'message' => '请求过于频繁，请稍后再试',
                'retry_after' => $retryAfter,
            ], 429);
        }

        RateLimiter::hit($key, $limits['decay_seconds']);

        $response = $next($request);

        return $response->header('X-RateLimit-Limit', $limits['max_attempts'])
            ->header('X-RateLimit-Remaining', RateLimiter::remaining($key, $limits['max_attempts']));
    }

    /**
     * 生成请求签名
     */
    protected function resolveRequestSignature(Request $request, string $limiterName): string
    {
        $userId = auth()->id() ?? $request->ip();
        return $limiterName . ':' . $userId;
    }

    /**
     * 获取限流配置
     */
    protected function getLimits(string $limiterName): array
    {
        $limits = [
            'escrow' => ['max_attempts' => 60, 'decay_seconds' => 60],
            'escrow-order' => ['max_attempts' => 10, 'decay_seconds' => 60],
            'escrow-chat' => ['max_attempts' => 30, 'decay_seconds' => 60],
            'escrow-proof' => ['max_attempts' => 10, 'decay_seconds' => 60],
        ];

        return $limits[$limiterName] ?? $limits['escrow'];
    }
}
