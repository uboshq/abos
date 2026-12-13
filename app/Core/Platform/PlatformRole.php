<?php

declare(strict_types=1);

namespace App\Core\Platform;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ প্ল্যাটফর্মের কর্মী ও তাঁদের কাজ — মালিক, ১৩ ডিসেম্বর ২০২৬: *"প্ল্যাটফর্মের কর্মী আমি ছাড়া আরও কয়েকজন থাকবে, সেটা যাতে ক্রিয়েট
 *   করে নেওয়া যায়"*।
 * ⭐ মালিক, ১৪ ডিসেম্বর ২০২৬: *"প্ল্যাটফর্ম অ্যাডমিন… সব ব্যবসায়ী ঢুকতে পারবে, সমস্ত ফুল পাওয়ার… প্ল্যাটফর্ম অ্যাডমিনও একজনই হবে।
 *   …সহযোগী লাগে এখানে আলাদা লোক নিয়োগ করতে পারবে, তাদের জন্য আলাদা রুল ক্রিয়েট করতে পারবে"*। "Owner" নামে কোনো রোল নেই —
 *   আন্তর্জাতিক রীতি (Google Workspace-এর Super Admin, Microsoft 365-এর Global Administrator)।
 *
 * ⓘ তিন রকম ভূমিকা:
 *   - প্ল্যাটফর্ম অ্যাডমিন ([[ADMIN]]) — একজনই, সব কাজ; পর্দা থেকে দেওয়া বা কাড়া যায় না, কেবল `platform:staff --transfer`-এ হস্তান্তর।
 *   - চারটা তৈরি ভূমিকা ([[PRESETS]]) — সাপোর্ট, অনবোর্ডিং, বিলিং, অডিটর।
 *   - অ্যাডমিনের বানানো ভূমিকা — `platform_roles` সারি, টিক দেওয়া কাজ নিয়ে; চাবি `custom_<id>`।
 * ⛔ এগুলো কোনো কোম্পানির রোল বা Spatie-অনুমতি **নয়**, আর সেটাই মূল কথা: কোম্পানির super_admin সব মডিউল-অনুমতি পান — প্ল্যাটফর্মের
 *   চাবি অনুমতি হলে প্রতিটা গ্রাহক-মালিক সব কোম্পানির প্ল্যাটফর্মে ঢুকে যেতেন। তাই ভূমিকাটা `users.platform_role`-এ, আর উত্তর এখান
 *   থেকে ([[PlatformGate]])। সীমানার নিয়ম (Nexus, ১১ নভেম্বর): যা কোম্পানির ভেতরের — সিস্টেম প্রশাসন; যা উপরের — প্ল্যাটফর্ম।
 * ⛔ `ABOS_PLATFORM` বন্ধ থাকলে (erp.adi.com.bd) কেউই প্ল্যাটফর্মের কর্মী নন — কলামে যা-ই লেখা থাকুক।
 */
final class PlatformRole
{
    public const ADMIN = 'platform_admin';

    public const SUPPORT = 'support';

    public const ONBOARDING = 'onboarding';

    public const BILLING = 'billing';

    public const VIEWER = 'viewer';

    /** ⓘ তৈরি ভূমিকা — অ্যাডমিন কাউকে দিতে পারেন; অ্যাডমিনের নিজেরটা এর মধ্যে নেই */
    public const PRESETS = [self::SUPPORT, self::ONBOARDING, self::BILLING, self::VIEWER];

    /** ⓘ পুরনো নাম — তালিকায় রাখা হয় যাতে আগের লেখা কোনো ঘর নীরবে "কেউ নন" না হয় ([[ROLES]]) */
    public const ROLES = [self::ADMIN, ...self::PRESETS];

    /**
     * কাজ → কোন তৈরি ভূমিকা পারে। নমুনার "ভূমিকা — কে কী পারেন" ছকের হুবহু।
     *
     * @var array<string, list<string>>
     */
    public const ABILITIES = [
        'view' => [self::ADMIN, self::SUPPORT, self::ONBOARDING, self::BILLING, self::VIEWER],
        'open' => [self::ADMIN, self::SUPPORT, self::ONBOARDING],   // কোম্পানি খোলা, অনুরোধ অনুমোদন/ফেরত
        'lifecycle' => [self::ADMIN, self::BILLING],                // স্থগিত, আবার চালু, বন্ধ
        'shape' => [self::ADMIN, self::SUPPORT],                    // মডিউল, সীমা, সম্পাদনা
        'plans' => [self::ADMIN, self::BILLING],                    // প্ল্যান ও দাম
        'catalog' => [self::ADMIN, self::SUPPORT],                  // ⭐ রেডিমেড ক্যাটালগ রাখা ও প্রকাশ (১৩ ডিসেম্বর ২০২৬)
        'staff' => [self::ADMIN],                                   // কর্মী যোগ ও ভূমিকা — কেবল অ্যাডমিন
    ];

    /** ⛔ অ্যাডমিনের বানানো ভূমিকায় টিক দেওয়া যায় এগুলোই — "কর্মী ও ভূমিকা" কেবল অ্যাডমিনের, নইলে কেউ নিজেকেই সব দিয়ে দিত */
    public const GRANTABLE = ['view', 'open', 'lifecycle', 'shape', 'plans', 'catalog'];

    /**
     * ⓘ এক অনুরোধে একবার পড়া — অ্যাপের সাথে বাঁধা, যাতে পরের অ্যাপ (পরের পরীক্ষা, পরের কাজ) পুরনো তালিকা না দেখে।
     *
     * @var array{0: int, 1: array<string, array{name: string, abilities: list<string>}>}|null
     */
    private static ?array $custom = null;

    public static function enabled(): bool
    {
        return (bool) config('abos.platform.enabled', false);
    }

    public static function of(?User $user): ?string
    {
        if ($user === null || ! self::enabled() || ! (bool) ($user->is_active ?? false)) {
            return null;
        }

        $role = (string) $user->platform_role;

        return $role === self::ADMIN || array_key_exists($role, self::assignable()) ? $role : null;
    }

    public static function allows(?User $user, string $ability): bool
    {
        $role = self::of($user);

        return $role !== null && in_array($ability, self::abilitiesOf($role), true);
    }

    /** @return list<string> */
    public static function abilitiesOf(string $role): array
    {
        if ($role === self::ADMIN || in_array($role, self::PRESETS, true)) {
            return array_values(array_keys(array_filter(self::ABILITIES, fn (array $who): bool => in_array($role, $who, true))));
        }

        return self::custom()[$role]['abilities'] ?? [];
    }

    /**
     * অ্যাডমিন কাকে কী দিতে পারেন — তৈরি চারটা, তারপর নিজের বানানোগুলো। চাবি → পর্দার নাম।
     *
     * @return array<string, string>
     */
    public static function assignable(): array
    {
        $out = [];
        foreach (self::PRESETS as $preset) {
            $out[$preset] = self::label($preset);
        }
        foreach (self::custom() as $key => $row) {
            $out[$key] = $row['name'];
        }

        return $out;
    }

    public static function label(?string $role): string
    {
        if ($role === null || $role === '') {
            return '—';
        }
        if (isset(self::custom()[$role])) {
            return self::custom()[$role]['name'];
        }

        $key = 'platform.roles.'.$role;
        $label = __($key);

        return is_string($label) && $label !== $key ? $label : $role;
    }

    /** ⓘ এখনকার প্ল্যাটফর্ম অ্যাডমিন — একজনই ([[\App\Console\Commands\PlatformStaff]]) */
    public static function admin(): ?User
    {
        return User::query()->where('platform_role', self::ADMIN)->orderBy('id')->first();
    }

    /**
     * অ্যাডমিনের বানানো ভূমিকা।
     *
     * @return array<string, array{name: string, abilities: list<string>}>
     */
    public static function custom(): array
    {
        $app = spl_object_id(app());
        if (self::$custom !== null && self::$custom[0] === $app) {
            return self::$custom[1];
        }
        if (! self::enabled() || ! Schema::hasTable('platform_roles')) {
            return [];
        }

        $rows = [];
        foreach (DB::table('platform_roles')->orderBy('name')->get(['key', 'name', 'abilities']) as $row) {
            $abilities = json_decode((string) $row->abilities, true);
            $rows[(string) $row->key] = [
                'name' => (string) $row->name,
                'abilities' => array_values(array_intersect(self::GRANTABLE, is_array($abilities) ? $abilities : [])),
            ];
        }

        self::$custom = [$app, $rows];

        return $rows;
    }

    /** ⓘ নতুন বা বদলানো ভূমিকার পর — পরের প্রশ্ন টেবিল থেকে আবার পড়ে */
    public static function forget(): void
    {
        self::$custom = null;
    }
}
