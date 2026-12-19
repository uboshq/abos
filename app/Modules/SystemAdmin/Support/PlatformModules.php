<?php

declare(strict_types=1);

namespace App\Modules\SystemAdmin\Support;

use App\Core\Contracts\ShapesANewCompany;
use App\Core\Platform\Models\PlatformEvent;
use App\Core\Services\MenuSwitches;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ একটা কোম্পানির মডিউল › মেনু-ভাগ › পর্দা — প্ল্যাটফর্ম থেকে চালু/বন্ধ (পরিকল্পনা ১৩ ডিসেম্বর ২০২৬, নমুনার "মডিউল ও মেনু" গাছ)।
 *
 * ⓘ নতুন কোনো সুইচ নয়: কোম্পানির নিজের কন্ট্রোল প্যানেলের একই চাবি ([[MenuSwitches::tree()]]) — তাই মেনু আঁকা আর বন্ধ পর্দায় ৪০৪
 *   আগের মতোই এক নিয়মে চলে; প্ল্যাটফর্ম কেবল আরেকটা দরজা।
 * ⛔ তালাবন্ধ মডিউল ([[ModuleBoard::locked()]] — হিসাব, মূল তথ্য, নিয়ন্ত্রণ, ব্যাকআপ, প্রশাসন) বন্ধ হয় না; ফর্মে এলেও উপেক্ষা।
 * ⓘ প্রতিটা বদল প্ল্যাটফর্মের খাতায় ([[PlatformEvent]]) — কে, কোন চাবি, আগে, পরে।
 */
final class PlatformModules implements ShapesANewCompany
{
    /**
     * ⭐ ব্যবসার ধরন → শুরুতে যে মডিউলগুলো চালু (তালাবন্ধগুলো সবসময় চালু)। `other` = সব চালু।
     * ⓘ কেবল শুরুর সাজ: খোলার পরে প্ল্যাটফর্ম বা কোম্পানির অ্যাডমিন যেকোনোটা চালু/বন্ধ করতে পারেন।
     */
    public const PRESETS = [
        'gadget_shop' => ['pos', 'sales', 'customer', 'inventory', 'purchase', 'supplier', 'promotion', 'approval', 'documents', 'notification', 'messaging', 'mail'],
        'grocery' => ['pos', 'sales', 'customer', 'inventory', 'purchase', 'supplier', 'promotion', 'approval', 'documents', 'notification', 'messaging', 'mail'],
        'pharmacy' => ['pos', 'sales', 'customer', 'inventory', 'purchase', 'supplier', 'approval', 'documents', 'notification', 'messaging', 'mail'],
        'service_centre' => ['service', 'pos', 'sales', 'customer', 'inventory', 'purchase', 'supplier', 'approval', 'documents', 'notification', 'messaging', 'mail'],
        'restaurant' => ['restaurant', 'pos', 'customer', 'inventory', 'purchase', 'supplier', 'approval', 'documents', 'notification', 'messaging', 'mail'],
        'distributor' => ['sales', 'customer', 'credit_control', 'promotion', 'purchase', 'supplier', 'inventory', 'finance', 'approval', 'hr',
            'sales_intel', 'documents', 'notification', 'messaging', 'mail', 'executive'],
        // ⭐ বিউটি ও ওয়েলনেস (মালিকের পরিকল্পনা v3.0, ১৯ ডিসেম্বর ২০২৬) — ছয় ধরন, একই মডিউলের সাজ
        'barber' => ['beauty', 'pos', 'sales', 'customer', 'inventory', 'purchase', 'supplier', 'promotion', 'hr', 'approval', 'documents', 'notification', 'messaging', 'mail'],
        'beauty_parlour' => ['beauty', 'pos', 'sales', 'customer', 'inventory', 'purchase', 'supplier', 'promotion', 'hr', 'approval', 'documents', 'notification', 'messaging', 'mail'],
        'spa' => ['beauty', 'pos', 'sales', 'customer', 'inventory', 'purchase', 'supplier', 'promotion', 'hr', 'approval', 'documents', 'notification', 'messaging', 'mail'],
        'nail_studio' => ['beauty', 'pos', 'sales', 'customer', 'inventory', 'purchase', 'supplier', 'promotion', 'hr', 'approval', 'documents', 'notification', 'messaging', 'mail'],
        'beauty_clinic' => ['beauty', 'pos', 'sales', 'customer', 'inventory', 'purchase', 'supplier', 'promotion', 'hr', 'approval', 'documents', 'notification', 'messaging', 'mail'],
        'beauty_chain' => ['beauty', 'pos', 'sales', 'customer', 'inventory', 'purchase', 'supplier', 'promotion', 'hr', 'approval', 'documents', 'notification', 'messaging', 'mail'],
    ];

    /** ⓘ সেলুনের ছয় ধরন */
    private const SALON_TYPES = ['barber', 'beauty_parlour', 'spa', 'nail_studio', 'beauty_clinic', 'beauty_chain'];

    /**
     * ⭐ ধরনের সাজে মডিউলের বাইরের সুইচ — চাবি => যে ধরনগুলোতে চালু।
     * ⓘ sales.screen_pos ডিফল্টে বন্ধ (ডিপোর জন্য), অথচ সেলুনের বিল কাউন্টারেই ধরে রাখা হয় ("টাকা নিন কাউন্টারে") — বন্ধ থাকলে নতুন সেলুন
     *   প্রথম বিলেই আটকায় (ডেমোর DEMOSALON, CO 19 ডিসেম্বর 2026)। ⓘ কেবল খোলার সাজ — আগের কোম্পানির সারিতে হাত নেই।
     *
     * @var array<string, list<string>>
     */
    public const PRESET_SETTINGS_ON = [
        'sales.screen_pos' => self::SALON_TYPES,
    ];

    public function __construct(
        private readonly MenuSwitches $switches,
        private readonly SettingsService $settings,
        private readonly ModuleBoard $board,
    ) {}

    /**
     * গাছটা, এই কোম্পানির এখনকার অবস্থাসহ।
     *
     * @return list<array{code: string, label: string, key: string, locked: bool, on: bool,
     *   groups: list<array{name: string, key: string, on: bool, items: list<array{label: string, key: string, on: bool}>}>}>
     */
    public function tree(Company $company): array
    {
        return CompanyContext::forCompany((int) $company->id, function (): array {
            $out = [];
            foreach ($this->switches->tree() as $module) {
                $locked = (bool) $module['essential'] || $this->board->locked($module['code']);
                $groups = [];
                foreach ($module['groups'] as $group) {
                    $items = [];
                    foreach ($group['items'] as $item) {
                        $items[] = ['label' => $item['label'], 'key' => $item['key'], 'on' => (bool) $this->settings->get($item['key'], true)];
                    }
                    $groups[] = ['name' => $group['name'], 'key' => $group['key'], 'on' => (bool) $this->settings->get($group['key'], true), 'items' => $items];
                }
                $out[] = ['code' => $module['code'], 'label' => $module['label'], 'key' => $module['key'], 'locked' => $locked,
                    'on' => $locked || (bool) $this->settings->get($module['key'], true), 'groups' => $groups];
            }

            return $out;
        });
    }

    /**
     * ফর্মে টিক দেওয়া চাবিগুলো → যা বদলাল কেবল তাই লেখা। ফর্মের বাইরের চাবি (গাছে নেই) উপেক্ষা।
     *
     * @param  list<string>  $on
     * @return int বদলের সংখ্যা
     */
    public function save(Company $company, array $on, User $by): int
    {
        $want = array_fill_keys(array_filter($on, 'is_string'), true);
        $changes = [];
        foreach ($this->tree($company) as $module) {
            if (! $module['locked'] && $module['on'] !== isset($want[$module['key']])) {
                $changes[$module['key']] = isset($want[$module['key']]);
            }
            foreach ($module['groups'] as $group) {
                if ($group['on'] !== isset($want[$group['key']])) {
                    $changes[$group['key']] = isset($want[$group['key']]);
                }
                foreach ($group['items'] as $item) {
                    if ($item['on'] !== isset($want[$item['key']])) {
                        $changes[$item['key']] = isset($want[$item['key']]);
                    }
                }
            }
        }

        return $this->write($company, $changes, $by, 'module');
    }

    /** ⭐ খোলার সময় ব্যবসার ধরনের সাজ — তালিকার বাইরের (তালাবন্ধ নয় এমন) মডিউল বন্ধ। `other` বা অচেনা ধরন হলে কিছুই বদলায় না। */
    public function preset(Company $company, string $type, ?User $by): int
    {
        $keep = self::PRESETS[$type] ?? null;
        if ($keep === null) {
            return 0;
        }

        $changes = [];
        foreach ($this->switches->tree() as $module) {
            if ($module['essential'] || $this->board->locked($module['code'])) {
                continue;
            }
            $changes[$module['key']] = in_array($module['code'], $keep, true);
        }
        foreach (self::PRESET_SETTINGS_ON as $key => $types) {
            if (in_array($type, $types, true)) {
                $changes[$key] = true;
            }
        }

        return $this->write($company, $changes, $by, 'preset', $type);
    }

    /** ⭐ প্ল্যানের সুবিধা — প্ল্যানে না থাকা (তালাবন্ধ নয় এমন) মডিউল বন্ধ; খালি তালিকা = সব খোলা, কিছু বদলায় না (১৫ ডিসেম্বর ২০২৬) */
    public function applyPlan(Company $company, ?array $codes, ?User $by, string $plan): int
    {
        if ($codes === null || $codes === []) {
            return 0;
        }
        $changes = [];
        foreach ($this->switches->tree() as $module) {
            if ($module['essential'] || $this->board->locked($module['code']) || in_array($module['code'], $codes, true)) {
                continue;
            }
            $changes[$module['key']] = false;
        }

        return CompanyContext::forCompany((int) $company->id, fn () => $this->write($company, array_filter($changes, fn ($on, $key) => (bool) $this->settings->get($key, true) !== $on, ARRAY_FILTER_USE_BOTH), $by, 'plan_modules', $plan));
    }

    /** @return list<array{code: string, label: string}> তালাবন্ধ নয় এমন মডিউল — প্ল্যানের সুবিধার ছকে */
    public function choosable(): array
    {
        $out = [];
        foreach ($this->switches->tree() as $module) {
            if (! $module['essential'] && ! $this->board->locked($module['code'])) {
                $out[] = ['code' => $module['code'], 'label' => $module['label']];
            }
        }

        return $out;
    }

    /** @param  array<string, bool>  $changes */
    private function write(Company $company, array $changes, ?User $by, string $action, ?string $reason = null): int
    {
        if ($changes === []) {
            return 0;
        }

        return DB::transaction(function () use ($company, $changes, $by, $action, $reason): int {
            CompanyContext::forCompany((int) $company->id, function () use ($changes): void {
                foreach ($changes as $key => $on) {
                    $this->settings->set($key, $on);
                }
            });
            foreach ($changes as $key => $on) {
                PlatformEvent::write($by, (int) $company->id, $action, $key, $on ? 'off' : 'on', $on ? 'on' : 'off', $reason);
            }

            return count($changes);
        });
    }
}
