<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Http\Middleware;

use App\Core\Support\CompanyContext;
use App\Modules\SalesIntel\Models\Connect\ApiCall;
use App\Modules\SalesIntel\Models\Connect\ApiKey;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * ⭐ বাইরের সফটওয়্যারের দরজা — `Authorization: Bearer abos_si_…` (নমুনা v4-এর পর্দা ১৯; মালিক, ৫ ডিসেম্বর ২০২৬)।
 *
 * ⓘ চাবিই কোম্পানি বলে: চাবি মিললে সেই কোম্পানির প্রসঙ্গ বসে, বাকি সব কোম্পানির ছাঁকা মডেলে। চাবি না মিললে বা বাতিল হলে ৪০১ —
 *   কোনটা কেন, বলা হয় না (অনুমান করে চাবি খোঁজা ঠেকাতে)।
 * ⓘ প্রতিটা ডাকের এক সারি ([[ApiCall]]) — পর্দার "আজ পাঠানো · আজ ফেরানো" আর ফেরানোর কারণ। লেখা ব্যর্থ হলেও উত্তর যায়।
 */
final class AuthenticatesAnApiKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = ApiKey::findActive((string) $request->bearerToken());

        if ($key === null) {
            return response()->json(['message' => __('sales_intel::connect.key_unknown')], 401);
        }

        CompanyContext::set((int) $key->company_id);
        $request->attributes->set('si_api_key', $key);
        $request->attributes->set('write_owner', 'si-key:'.$key->id);

        $response = $this->refusal($request, $key) ?? $next($request);

        try {
            $error = null;
            if ($response->getStatusCode() >= 400) {
                $body = json_decode((string) $response->getContent(), true);
                $error = mb_substr((string) (is_array($body) ? ($body['message'] ?? '') : ''), 0, 500) ?: null;
            }
            ApiCall::query()->create([
                'api_key_id' => $key->id,
                'method' => $request->method(),
                'path' => mb_substr($request->path(), 0, 190),
                'status' => $response->getStatusCode(),
                'idempotency_key' => mb_substr((string) $request->header('Idempotency-Key', ''), 0, 64) ?: null,
                'entry_id' => $request->attributes->get('si_entry_id'),
                'error' => $error,
            ]);
            $key->forceFill(['last_used_at' => now()])->saveQuietly();
        } catch (Throwable $e) {
            report($e);
        }

        return $response;
    }

    /**
     * ⭐ ডিপোর সম্মতি আর দিনের সীমা (নমুনা v6-এর পর্দা ২৪; মালিক, ৭ ডিসেম্বর ২০২৬)।
     *
     * ⓘ চাবি চেনা গেছে বলেই এখানে কারণটা বলা যায় (৪০৩, ৪২৯) — চাবিওয়ালা সফটওয়্যার জানে কেন থামল, আর ডাকটা খাতায় ওঠে।
     * ⓘ দিনের সীমা কেবল পাঠানোয় (POST) — পড়া (কোডের তালিকা) সীমার বাইরে, মিনিটের সাধারণ throttle সেখানে যথেষ্ট।
     */
    private function refusal(Request $request, ApiKey $key): ?Response
    {
        if (! $key->consentAllows()) {
            return response()->json(['message' => __('sales_intel::connect.consent_'.$key->consent)], 403);
        }

        if ($key->per_day !== null && $request->isMethod('POST')) {
            $sent = ApiCall::query()->where('api_key_id', $key->id)->where('method', 'POST')
                ->where('created_at', '>=', now()->startOfDay())->where('status', '<', 400)->count();
            if ($sent >= $key->per_day) {
                return response()->json(['message' => __('sales_intel::connect.per_day_reached', ['n' => $key->per_day])], 429,
                    ['Retry-After' => (string) (int) now()->diffInSeconds(now()->addDay()->startOfDay(), true)]);
            }
        }

        return null;
    }
}
