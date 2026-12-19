<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Platform\Models\CompanyApiKey;
use App\Core\Platform\PlatformRole;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * ⭐ কোম্পানির API চাবি (`Authorization: Bearer mgo_…`) — ১৬ ডিসেম্বর ২০২৬।
 * ⛔ প্ল্যাটফর্ম বন্ধ → ৪০৪; চাবি অচেনা/বাতিল → ৪০১; অধিকার নেই → ৪০৩; বন্ধ কোম্পানি → ৪০৩; সীমা পার → ৪২৯।
 * ⓘ কোম্পানির প্রসঙ্গ চাবি থেকেই — অনুরোধ অন্য কোম্পানির নাম বলে কিছু পায় না।
 */
final class AuthenticatesCompanyKey
{
    public function handle(Request $request, Closure $next, string $scope = 'read'): Response
    {
        abort_unless(PlatformRole::enabled(), 404);

        $key = CompanyApiKey::findActive((string) $request->bearerToken());

        if ($key === null) {
            return $this->refuse(401, 'Unknown or revoked key.', $scope);
        }

        if (! $key->can($scope)) {
            return $this->refuse(403, "This key has no '{$scope}' scope.", $scope);
        }

        if (! (bool) Company::query()->whereKey($key->company_id)->value('is_active')) {
            return $this->refuse(403, 'The company is closed.', $scope);
        }

        $bucket = 'company-key:'.$key->id;
        if (! RateLimiter::attempt($bucket, max(1, $key->per_minute), fn () => true, 60)) {
            return $this->refuse(429, 'Too many requests.', $scope)->header('Retry-After', (string) RateLimiter::availableIn($bucket));
        }

        CompanyContext::set($key->company_id);
        $request->attributes->set('company_api_key', $key);
        // Beauty digital D7 (19 Dec 2026): the writer is the key - two keys of one company never share an Idempotency-Key ([[RemembersAPhoneWrite]])
        $request->attributes->set('write_owner', 'company-key:'.$key->id);

        if ($key->last_used_at === null || $key->last_used_at->lt(now()->subMinute())) {
            $key->forceFill(['last_used_at' => now()])->saveQuietly();
        }

        return $next($request);
    }

    private function refuse(int $code, string $message, string $scope): \Illuminate\Http\JsonResponse
    {
        // ⓘ SCIM-এর ভুলের ছক আলাদা (RFC 7644 §3.12)
        return $scope === 'scim'
            ? response()->json(['schemas' => ['urn:ietf:params:scim:api:messages:2.0:Error'], 'status' => (string) $code, 'detail' => $message], $code)
            : response()->json(['message' => $message], $code);
    }
}
