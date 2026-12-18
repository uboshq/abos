<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Services\SettingsService;
use App\Core\Support\Money;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * ⭐ CRM চতুর্থ ফাঁক ২৬ — ঘর-স্তরের অনুমতি (Salesforce field-level security / HubSpot sensitive properties-এর মতো)।
 *
 * ⓘ কোম্পানি পাহারা চালু করলে ফোন আর ইমেইল দেখতে লাগে `crm.fields.contact`, আর ডিল/লিডের টাকার অঙ্ক দেখতে লাগে
 *   `crm.fields.value`। চাবি ছাড়া CRM-এর তালিকা, রিপোর্ট আর রিপোর্টের CSV-তে ঘরটা ঢাকা পড়ে (রিপোর্টে কলামটাই থাকে না)।
 * ⛔ পাহারা নিজে থেকে চালু হয় না (ডিফল্ট বন্ধ) — নইলে ডিপ্লয়ের দিন সবাই হঠাৎ নম্বর হারাত। চালু/বন্ধ `crm.fields.manage`।
 * ⓘ রেকর্ড বদলায় না, শুধু দেখানো — কাউন্টার বা বিক্রির পাতা ছোঁয় না।
 */
final class FieldGuard
{
    public const SETTING = 'crm.fields.guard';

    public const CONTACT = 'crm.fields.contact';

    public const VALUE = 'crm.fields.value';

    public const MANAGE = 'crm.fields.manage';

    public const HIDDEN = '••••';

    public function __construct(private readonly SettingsService $settings) {}

    public function on(): bool
    {
        return (bool) $this->settings->get(self::SETTING, false);
    }

    public function turn(bool $on): void
    {
        $this->settings->set(self::SETTING, $on);
    }

    public function seesContact(?User $user = null): bool
    {
        return $this->sees(self::CONTACT, $user);
    }

    public function seesValue(?User $user = null): bool
    {
        return $this->sees(self::VALUE, $user);
    }

    public function phone(mixed $value, ?User $user = null): string
    {
        return $this->show((string) ($value ?? ''), $this->seesContact($user));
    }

    public function email(mixed $value, ?User $user = null): string
    {
        return $this->show((string) ($value ?? ''), $this->seesContact($user));
    }

    /** টাকার অঙ্ক — দেখা গেলে Money::format, নইলে ঢাকা; ফাঁকা থাকলে ফাঁকা */
    public function money(mixed $value, ?User $user = null): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return $this->seesValue($user) ? Money::format($value) : self::HIDDEN;
    }

    private function show(string $value, bool $sees): string
    {
        return $value === '' || $sees ? $value : self::HIDDEN;
    }

    private function sees(string $key, ?User $user): bool
    {
        if (! $this->on()) {
            return true;
        }
        $user ??= Auth::user();

        return $user instanceof User && $user->can($key);
    }
}
