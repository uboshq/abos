<?php

declare(strict_types=1);

namespace App\Core\Engines\Retention;

/**
 * ⭐ একটা তাগিদ — কাকে, কোন পথে, কী লেখা, আর কোন চাবিতে একবারই ([[RetentionEngine::send()]])।
 *
 * ⓘ `promotional` = বিজ্ঞাপন (আবার বুকিং, শুভেচ্ছা, হারানো গ্রাহককে ডাকা) — গ্রাহকের SMS-সম্মতি না থাকলে যায় না।
 *   মতামত চাওয়া সেবার খবর, বিজ্ঞাপন নয়; তবু কোম্পানি নিজে চালু না করলে কিছুই যায় না ([[Contracts\RetentionSource::on()]])।
 * ⓘ `meta` — উৎস নিজের কাজে রাখে (যেমন মতামতের টোকেন); ইঞ্জিন পড়ে না।
 */
final class Nudge
{
    /** @param array<string, mixed> $meta */
    public function __construct(
        public readonly string $kind,
        public readonly string $key,
        public readonly int $customerId,
        public readonly ?string $phone,
        public readonly string $body,
        public readonly bool $promotional,
        public readonly array $meta = [],
    ) {}
}
