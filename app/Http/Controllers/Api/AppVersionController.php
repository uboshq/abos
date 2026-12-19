<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Core\Security\SingleSignOn;
use App\Core\Support\Release;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "আমি কি পুরনো?" — ফোনের প্রশ্ন, লগইনের আগেই।
 *
 * ⓘ চুক্তি §৬। ⚠️ এই একটাই দরজা যেখানে টোকেন লাগে না: যে বিল্ড লগইনই
 * করতে পারে না, ঠিক তাকেই বলা দরকার সে পুরনো।
 *
 * ── ⛔ ঠিকঠাক বসানো না থাকলে উত্তর 503, "পুরনো" নয় ──────────────────
 * ⓘ ফোন ব্যর্থ পরীক্ষায় কিছুই করে না (চুক্তির নিয়ম ক)। ⚠️ কিন্তু
 * `versionCode: 0` বা আন্দাজি URL দিলে সেটা একটা আসল উত্তরের মতো
 * দেখাত — আর `minimumCode` ভুল হলে মাঠের প্রতিটা ফোনে দেয়াল উঠত,
 * নেট থাকা অবস্থাতেই। তাই অর্ধেক-বসানো মানও "বসানো নেই"।
 *
 * ── ⛔ অ্যাপ নিজে APK বসায়, তাই তিনটা দেয়াল (মালিকের সিদ্ধান্ত, ২৭ সেপ্টেম্বর) ──
 * `url` কেবল https · `apkSha256` ৬৪ অক্ষরের ছোট-হাতের hex · `sizeBytes`
 * ধনাত্মক সংখ্যা। ⚠️ একটাও না মিললে 503 — যে ফাইল ফোন মিলিয়ে দেখতে পারে
 * না, সেটা বসানোর পথ সার্ভার খোলে না।
 */
class AppVersionController extends Controller
{
    /** ⭐ অ্যাপের দুই রূপ — ABOS আর Managio (মালিক, ২০ ডিসেম্বর ২০২৬); অচেনা বা না-বলা রূপ মানে ABOS, আগের মতো */
    public const FLAVOURS = ['abos' => 'android', 'managio' => 'android_managio'];

    public function __invoke(Request $request): JsonResponse
    {
        $flavour = self::flavourOf($request);
        $body = self::release($flavour);

        // ⓘ ওয়েবের সংস্করণও পাশে — ফোন বলতে পারে কোন সার্ভারের সাথে কথা বলছে (মালিক, ২৪ অক্টোবর ২০২৬)
        if ($body === null) {
            return response()->json(['configured' => false, 'web_version' => Release::forApi(), 'ssoWays' => self::ssoWays()], 503);
        }

        $body['web_version'] = Release::forApi();
        // ⭐ লগইনের পর্দায় কোন বোতাম — কোনো কোম্পানিতে চালু আর চাবি বসানো Google / Microsoft / SSO (ফোনের SSO, ৯ ডিসেম্বর ২০২৬;
        //   ওয়েবের লগইন পাতার একই উত্তর, [[SingleSignOn::offeredAnywhere()]]); ⓘ কোম্পানির নাম নয়, কেবল provider
        $body['ssoWays'] = self::ssoWays();

        $android = (array) config('mobile.'.self::FLAVOURS[$flavour]);
        $body['flavor'] = $flavour;

        /*
         * ⚠️ নোট দুই ভাষাতেই, নাহলে নেই (চুক্তির নিয়ম ঘ) — এক ভাষার নোট
         * অন্য ভাষার ফোনে অপঠিত লেখা হয়ে বসত।
         */
        $bn = trim((string) ($android['note']['bn'] ?? ''));
        $en = trim((string) ($android['note']['en'] ?? ''));

        if ($bn !== '' && $en !== '') {
            $body['note'] = ['bn' => $bn, 'en' => $en];
        }

        return response()->json($body);
    }

    /**
     * ⭐ সার্ভার যে সর্বনিম্ন বিল্ড মানে — কেবল পুরো বসানো থাকলে, নইলে null ([[RefuseRetiredAppBuilds]], পূর্ণ নিরীক্ষা §৯ ⚠️৯,
     * ১৮ অক্টোবর ২০২৬)। ⛔ ফোনের দেয়াল যে মানে ওঠে, সার্ভারের ৪২৬-ও ঠিক সেই মানে: অর্ধেক-বসানো .env-এ দুটোই ঘুমায়, নইলে
     * মাঠের প্রতিটা ফোনের লেখা বন্ধ হতো অথচ ফোন জানত না নতুনটা কোথায়।
     */
    public static function enforcedMinimum(string $flavour = 'abos'): ?int
    {
        return self::release($flavour)['minimumCode'] ?? null;
    }

    /** ⓘ ফোন কোন রূপ — `X-App-Flavor` হেডার, নয়তো `?flavor=`; অচেনা মান বা কিছু না বললে `abos` (পুরনো ABOS অ্যাপ হেডার পাঠায় না) */
    public static function flavourOf(Request $request): string
    {
        $said = strtolower(trim((string) ($request->header('X-App-Flavor') ?? $request->query('flavor', ''))));

        return array_key_exists($said, self::FLAVOURS) ? $said : 'abos';
    }

    /**
     * ⭐ লগইনের পাতায় কোন বোতাম (google/microsoft) — কোথাও পুরো বসানো আর চালু থাকলে তবেই; চাবি ফাঁকা থাকলে খালি তালিকা,
     * ফোন কোনো বোতাম দেখায় না। কোম্পানির নাম বা চাবি এখানে যায় না — কেবল provider-এর নাম।
     *
     * @return list<string>
     */
    private static function ssoWays(): array
    {
        return app(SingleSignOn::class)->offeredAnywhere();
    }

    /**
     * পুরো বসানো রিলিজ, নইলে null
     *
     * @return array{versionCode: int, versionName: string, url: string, apkSha256: string, sizeBytes: int, minimumCode: int}|null
     */
    private static function release(string $flavour = 'abos'): ?array
    {
        $android = (array) config('mobile.'.(self::FLAVOURS[$flavour] ?? 'android'));

        $code = self::whole($android['version_code'] ?? null);
        $minimum = self::whole($android['minimum_code'] ?? null);
        $url = trim((string) ($android['url'] ?? ''));
        $sha = trim((string) ($android['apk_sha256'] ?? ''));
        $size = self::whole($android['size_bytes'] ?? null);

        /*
         * ⛔ minimumCode > versionCode মানে সবচেয়ে নতুন বিল্ডও "আর চলবে না"
         * — অর্থাৎ কোনো ফোনই বাঁচত না। ⓘ ওটা ভুল বসানো, সিদ্ধান্ত নয়।
         */
        if ($code === null || $minimum === null || $minimum > $code
            || ! str_starts_with($url, 'https://')
            || preg_match('/^[0-9a-f]{64}$/', $sha) !== 1
            || $size === null) {
            return null;
        }

        return [
            'versionCode' => $code,
            'versionName' => (string) ($android['version_name'] ?? ''),
            'url' => $url,
            'apkSha256' => $sha,
            'sizeBytes' => $size,
            'minimumCode' => $minimum,
        ];
    }

    /** একটা ধনাত্মক পূর্ণসংখ্যা, নাহলে null — "3a" বা "" মানে বসানো নেই। */
    private static function whole(mixed $value): ?int
    {
        $value = trim((string) $value);

        return preg_match('/^[1-9][0-9]{0,9}$/', $value) === 1 ? (int) $value : null;
    }
}
