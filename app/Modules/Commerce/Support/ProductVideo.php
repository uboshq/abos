<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Support;

/**
 * ⭐ গ্যাপ ২৭ — পণ্যের পাতায় ভিডিও: শুধু লিংক, কয়েকটা ঠিক করা ঠিকানা (YouTube, Vimeo); ফাইল তোলা নয়।
 *
 * ⛔ বসানো হয় কেবল কুকি-ছাড়া ঠিকানায় — youtube-nocookie.com আর player.vimeo.com `dnt=1` — আর CSP-র `frame-src`-এ
 *    শুধু এই দুটো ([[ContentSecurityPolicy]])। অন্য যেকোনো ঠিকানা বাতিল; ID-র আকার মিলিয়ে নেওয়া, ঠিকানা থেকে কিছু বসানো নয়।
 */
final class ProductVideo
{
    /** @var list<string> CSP-র frame-src */
    public const FRAMES = ['https://www.youtube-nocookie.com', 'https://player.vimeo.com'];

    /** লিংক থেকে বসানোর ঠিকানা; চেনা না হলে null */
    public static function embed(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '' || mb_strlen($url) > 300) {
            return null;
        }
        $parts = parse_url($url);
        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])) {
            return null;
        }
        $host = strtolower((string) $parts['host']);
        $path = (string) ($parts['path'] ?? '');
        parse_str((string) ($parts['query'] ?? ''), $query);

        $youtube = match (true) {
            in_array($host, ['www.youtube.com', 'youtube.com', 'm.youtube.com'], true) && $path === '/watch' => (string) ($query['v'] ?? ''),
            in_array($host, ['www.youtube.com', 'youtube.com', 'm.youtube.com'], true) && preg_match('#^/(?:shorts|embed|live)/([^/]+)$#', $path, $m) === 1 => $m[1],
            $host === 'youtu.be' && preg_match('#^/([^/]+)$#', $path, $m) === 1 => $m[1],
            default => null,
        };
        if ($youtube !== null) {
            return preg_match('/^[A-Za-z0-9_-]{11}$/', $youtube) === 1 ? 'https://www.youtube-nocookie.com/embed/'.$youtube : null;
        }

        $vimeo = match (true) {
            in_array($host, ['vimeo.com', 'www.vimeo.com'], true) && preg_match('#^/([0-9]{1,12})$#', $path, $m) === 1 => $m[1],
            $host === 'player.vimeo.com' && preg_match('#^/video/([0-9]{1,12})$#', $path, $m) === 1 => $m[1],
            default => null,
        };

        return $vimeo !== null ? 'https://player.vimeo.com/video/'.$vimeo.'?dnt=1' : null;
    }
}
