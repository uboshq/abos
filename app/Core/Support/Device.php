<?php

declare(strict_types=1);

namespace App\Core\Support;

/**
 * ⓘ ব্রাউজারের লম্বা লেখা (User-Agent) থেকে মানুষের পড়ার মতো নাম — "Chrome · Windows", "ABOS অ্যাপ · Android"।
 * ⓘ পুরো লেখাটা খাতায় থাকে, পাতায় সারির ওপর ধরলে দেখা যায় — এখানে কেবল ছোট নাম।
 * ⓘ কোরে (৮ ডিসেম্বর ২০২৬): লগইনের কার্ড, QR আর শেষ প্রবেশের লাইনও এটা পড়ে — কোর কোনো মডিউলের নাম জানে না
 *   ([[BoundariesTest]]), তাই আগের `Assistant\Support\Device` এখানে সরল, লেখাগুলো `core.device.*`-এ।
 */
final class Device
{
    public static function name(?string $agent, ?string $channel = null): string
    {
        $ua = (string) $agent;

        if ($ua === '' && $channel === 'system') {
            return (string) __('core.device.system');
        }

        if ($ua === '') {
            return '—';
        }

        $app = $channel === 'app' || str_contains($ua, 'Dart/') || str_contains($ua, 'okhttp') || str_contains($ua, 'ABOS');
        $browser = match (true) {
            $app => (string) __('core.device.app'),
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'OPR/') => 'Opera',
            str_contains($ua, 'SamsungBrowser') => 'Samsung',
            str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Chrome/') => 'Chrome',
            str_contains($ua, 'Safari/') => 'Safari',
            default => (string) __('core.device.browser'),
        };
        $os = match (true) {
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iPhone',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Mac OS') => 'Mac',
            str_contains($ua, 'Linux') => 'Linux',
            default => '',
        };

        return $os === '' ? $browser : $browser.' · '.$os;
    }
}
