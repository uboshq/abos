<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Support;

/**
 * ⭐ গেটওয়ে বা কুরিয়ারের চাবি কাজ করে কি না — পর্দার "সংযোগ পরীক্ষা" বোতামের উত্তর (৩১ ডিসেম্বর ২০২৬)।
 *
 * ⛔ `said` অন্য পক্ষের নিজের কথা — ছোট করে, আর কোনো চাবি বা টোকেন সেখানে যায় না ([[tidy()]])।
 */
final class ConnectionCheck
{
    private function __construct(public readonly bool $ok, public readonly ?string $said) {}

    public static function works(?string $said = null): self
    {
        return new self(true, $said);
    }

    /** ⓘ `null` = কোনো উত্তরই আসেনি */
    public static function fails(?string $said): self
    {
        return new self(false, $said === null ? null : self::tidy($said));
    }

    /** @return array{ok: bool, said: string|null} */
    public function toArray(): array
    {
        return ['ok' => $this->ok, 'said' => $this->said];
    }

    /** @param list<string> $secrets উত্তরে ফিরে এলে মুছে ফেলার চাবিগুলো */
    public static function tidy(string $said, array $secrets = []): string
    {
        foreach ($secrets as $secret) {
            if (mb_strlen($secret) >= 4) {
                $said = str_replace($secret, '***', $said);
            }
        }

        return mb_substr(trim((string) preg_replace('/\s+/u', ' ', strip_tags($said))), 0, 200);
    }
}
