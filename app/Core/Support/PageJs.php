<?php

declare(strict_types=1);

namespace App\Core\Support;

/**
 * ⭐ পাতার নিজের JS — যে কোড কেবল কয়েকটা পাতায় লাগে, সেটা সবার `app.js`-এ নয় (D-01, ৩০ ডিসেম্বর ২০২৬; [[PageCss]]-এর জোড়া)।
 *
 * ⛔ নতুন নাম যোগ করলে `vite.config.js`-এর তালিকাতেও — [[EveryCounterPageBringsItsCodeTest]] দুটো মেলায়।
 */
final class PageJs
{
    /** @var array<string, string> পাতার নাম → তার ফাইল ([[x-page-js]] দিয়ে চাওয়া) */
    public const PAGES = [
        'counter' => 'resources/js/counter-app.js',
    ];

    public static function page(string $name): string
    {
        return self::PAGES[$name] ?? throw new \InvalidArgumentException("No page script named '{$name}'; known: ".implode(', ', array_keys(self::PAGES)).'.');
    }
}
