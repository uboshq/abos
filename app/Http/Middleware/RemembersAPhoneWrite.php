<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Support\CompanyContext;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * ⭐ ফোনের একটা লেখা একবারই — `Idempotency-Key` হেডার ধরে (পুরো ERP অডিট, ৬ অক্টোবর ২০২৬, ফোন ⚠️১২: নেট ধীর হলে বা দুবার
 * চাপলে জমার বিজ্ঞপ্তি, আদেশ, DO আর ফেরত দুটো করে লেখা হত — হিসাবরক্ষকের তালিকায় নকল, আদেশে দুবার বাকির যাচাই)।
 *
 * <p>ফোন প্রতিটা কাজে নিজে একটা চাবি বানায় আর একই কাজ আবার পাঠালে একই চাবি দেয়। প্রথমবার কাজটা চলে আর সফল উত্তরটা মনে থাকে
 * (২৪ ঘণ্টা); একই চাবি আবার এলে কাজ না চালিয়ে সেই উত্তর ফেরে, `Idempotent-Replay: true` সহ। একই মুহূর্তে দুটো এলে তালা — একটা
 * চলে, অন্যটা তার উত্তর পায়। ⓘ কেবল সফল উত্তর মনে রাখা হয়: ফেরানো কাজ ঠিক করে পাঠালে নতুন চাবি (ফোনের নিয়ম)।
 * ⓘ হেডার না থাকলে কিছুই বদলায় না — পুরনো অ্যাপ আগের মতো চলে।
 *
 * <p>চাবির পরিসর কোম্পানি + মানুষ + পথ — অন্যের চাবি জেনে তার উত্তর পাওয়া যায় না।
 */
final class RemembersAPhoneWrite
{
    private const TTL_SECONDS = 86400;

    /**
     * @param  string|null  $mode  `required` — চাবি ছাড়া লেখা ফেরে (৪২৮): নতুন ফোন-দরজায় (মজুদ, টাকা, মান যাচাই, সিরিয়াল; fe-র
     *                             সিদ্ধান্ত, ১৭ অক্টোবর ২০২৬ — a5-এর পর্যালোচনা: চাবি ছাড়া আবার পাঠালে দুবার বসত)। ⓘ পুরনো দরজা
     *                             আগের মতো ঐচ্ছিক — পুরনো অ্যাপ যেন না ভাঙে।
     */
    public function handle(Request $request, Closure $next, ?string $mode = null): Response
    {
        $key = (string) $request->header('Idempotency-Key', '');

        if ($mode === 'required' && $request->isMethod('POST') && $key === '') {
            return response()->json(['message' => __('sync.idempotency_key_required')], 428);
        }

        // ⓘ POST আর DELETE — ফেরানো/মোছাও একবারের কাজ; আবার পাঠালে প্রথম উত্তর (fe, ১৭ অক্টোবর ২০২৬: ভার ফেরানো)
        if (! in_array($request->method(), ['POST', 'DELETE'], true) || $key === '') {
            return $next($request);
        }

        abort_unless(preg_match('/^[A-Za-z0-9_-]{8,64}$/', $key) === 1, 422, __('validation.regex', ['attribute' => 'Idempotency-Key']));

        // ⓘ লগইন ছাড়া দরজায় (সেলস ইন্টেলিজেন্সের API চাবি, ৫ ডিসেম্বর ২০২৬) লেখক = চাবি — নইলে একই কোম্পানির দুই চাবির একই Idempotency-Key মিশে যেত
        $owner = $request->attributes->get('write_owner') ?? $request->user()?->getAuthIdentifier();
        $slot = 'phone-write:'.sha1(implode('|', [CompanyContext::id(), $owner, $request->path(), $key]));

        if (($seen = Cache::get($slot)) !== null) {
            return $this->replay($seen, $request);
        }

        try {
            return Cache::lock($slot.':lock', 30)->block(15, fn (): Response => $this->writeOnce($slot, $request, $next));
        } catch (LockTimeoutException) {
            /*
             * প্রথমটা এখনো লেখা হচ্ছে — ৫০০ নয়, "একটু পরে আবার" (নিরীক্ষা, অংশ ৮; ২৯ ডিসেম্বর ২০২৬)।
             * ⓘ ৪০৯ নয়: ফোনে ৪০৯ মানে "একই চাবি, অন্য লেখা" — শেষ উত্তর; এখানে একই চাবিতে আবার পাঠালেই প্রথমটার উত্তর মেলে।
             */
            return response()->json(['message' => __('sync.still_writing')], 503, ['Retry-After' => '5']);
        }
    }

    /** তালার ভেতরে — আগে লেখা হয়ে থাকলে সেই উত্তর, নাহলে লেখা আর উত্তরটা মনে রাখা */
    private function writeOnce(string $slot, Request $request, Closure $next): Response
    {
        // ⓘ তালার অপেক্ষায় থাকতে অন্যজন শেষ করে থাকলে — তার উত্তর
        if (($seen = Cache::get($slot)) !== null) {
            return $this->replay($seen, $request);
        }

        $response = $next($request);

        if ($response->getStatusCode() >= 200 && $response->getStatusCode() < 300) {
            Cache::put($slot, [
                'status' => $response->getStatusCode(),
                'body' => (string) $response->getContent(),
                'type' => (string) $response->headers->get('Content-Type', 'application/json'),
                'sent' => self::fingerprint($request),
            ], self::TTL_SECONDS);
        }

        return $response;
    }

    /** ঘরগুলোর ছাপ — ফাইল বাদে, ক্রম না মেনে; multipart-এর সীমানা প্রতিবার আলাদা, তাই কাঁচা লেখা নয় */
    private static function fingerprint(Request $request): string
    {
        return sha1(json_encode(\Illuminate\Support\Arr::sortRecursive($request->except(array_keys($request->allFiles())))) ?: '');
    }

    /** @param  array{status: int, body: string, type: string, sent?: string}  $seen */
    private function replay(array $seen, Request $request): Response
    {
        // ⛔ একই চাবি, অন্য লেখা — আগেরটাই বসে আছে; পুরনো উত্তর নতুন লেখার সাফল্য বলে দেখানো নয় (ফোন লাইন-ধরে নিরীক্ষা §৭,
        // ১৫ অক্টোবর ২০২৬; [[AChangedResendIsNotTakenForTheFirstTest]])। পুরনো সারিতে হ্যাশ না থাকলে আগের মতো।
        if (isset($seen['sent']) && $seen['sent'] !== self::fingerprint($request)) {
            return response()->json(['message' => __('sync.same_key_other_content')], 409);
        }

        return response($seen['body'], $seen['status'], [
            'Content-Type' => $seen['type'],
            'Idempotent-Replay' => 'true',
        ]);
    }
}
