<?php

declare(strict_types=1);

namespace App\Modules\SystemAdmin\Support;

use App\Core\Contracts\ShapesANewCompany;
use App\Core\Platform\BusinessKinds;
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

    /**
     * ⭐ খোলার সময় ব্যবসার ধরনের সাজ — ধরনের তালিকার বাইরের (তালাবন্ধ নয় এমন) মডিউল বন্ধ, তালিকারগুলো চালু।
     * ⓘ তালিকা এক জায়গায়: [[config/business_kinds.php]] ([[BusinessKinds]], ২০ ডিসেম্বর ২০২৬)। অচেনা ধরন হলে কিছুই বদলায় না।
     */
    /** @param  string|list<string>  $type  one kind or several ([[BusinessKinds::merged()]], 20 Dec 2026) */
    public function preset(Company $company, string|array $type, ?User $by): int
    {
        $known = array_values(array_filter((array) $type, fn ($k): bool => BusinessKinds::exists((string) $k)));
        if ($known === []) {
            return 0;
        }

        return $this->write($company, $this->presetChanges($company, $known), $by, 'preset', implode(',', $known));
    }

    /**
     * ⭐ ধরনটা বসালে কোন মডিউলের সুইচ বদলাবে — কেবল যেগুলো সত্যিই বদলায় (আগে দেখানোর জন্যও)।
     * ⓘ ফুল অ্যাক্সেস (তালিকা null) = নিজে থেকে চালু থাকা সব মডিউল চালু; যেটা নিজে বন্ধ থাকে (বিউটি, রেস্টুরেন্ট, সার্ভিস) সেটা যেমন আছে। প্ল্যানের নিজের মডিউল-তালিকা থাকলে তার বাইরেরটা এখান থেকে চালু হয় না।
     *
     * @return array<string, bool> মডিউলের চাবি => চালু কি না
     */
    public function presetChanges(Company $company, string|array $type): array
    {
        // ⓘ several kinds: the modules of all of them together ([[BusinessKinds::merged()]])
        $keep = BusinessKinds::merged((array) $type)['modules'];
        $plan = $company->platformPlan?->modules;
        $plan = is_array($plan) && $plan !== [] ? $plan : null;

        return CompanyContext::forCompany((int) $company->id, function () use ($keep, $plan): array {
            $changes = [];
            foreach ($this->switches->tree() as $module) {
                if ($module['essential'] || $this->board->locked($module['code'])) {
                    continue;
                }
                // ⓘ full access (list null) opens what a module opens by default; a module that starts off (beauty, restaurant, service -
                //   a trade's own) is left as the company has it, neither forced on nor off (km1 red, 20 Dec 2026: "other" turned them on)
                if ($keep === null && ! (bool) ($this->settings->definitions()[$module['key']]['default'] ?? true)) {
                    continue;
                }
                $on = $keep === null || in_array($module['code'], $keep, true);
                // ⓘ the plan's own list is the plan's business ([[applyPlan()]]): the kind never switches on what the plan leaves out
                if ($on && $plan !== null && ! in_array($module['code'], $plan, true)) {
                    continue;
                }
                if ((bool) $this->settings->get($module['key'], true) !== $on) {
                    $changes[$module['key']] = $on;
                }
            }

            return $changes;
        });
    }

    /** @return array<string, string> মডিউলের চাবি => কোড (আগে দেখানোর পাতায় নাম বসাতে) */
    public function codesByKey(): array
    {
        $out = [];
        foreach ($this->switches->tree() as $module) {
            $out[(string) $module['key']] = (string) $module['code'];
        }

        return $out;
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
