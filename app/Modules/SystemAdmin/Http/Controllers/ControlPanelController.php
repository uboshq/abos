<?php

declare(strict_types=1);

namespace App\Modules\SystemAdmin\Http\Controllers;

use App\Core\Engines\Print\PaperSize;
use App\Core\ListFilter\Facets;
use App\Core\Module\ModuleRegistry;
use App\Core\Services\ListExport;
use App\Core\Services\MenuBuilder;
use App\Core\Services\MenuSwitches;
use App\Core\Services\OwnedSettings;
use App\Core\Services\SettingOptions;
use App\Core\Services\SettingsService;
use App\Core\Services\SignedSettings;
use App\Core\Support\CompanyContext;
use App\Core\Support\DateFormat;
use App\Core\Support\PhoneInput;
use App\Core\Support\PlainNumber;
use App\Http\Controllers\Controller;
use App\Models\AuditFieldChange;
use App\Models\AuditTrail;
use App\Models\Setting;
use App\Models\SettingChange;
use App\Modules\SystemAdmin\Support\ControlPanelTabs;
use App\Modules\SystemAdmin\Support\ControlSubjects;
use App\Modules\SystemAdmin\Support\ModuleBoard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Control Panel — সব মডিউলের সুইচ এক জায়গায়।
 *
 * প্রতিটা মডিউলের নিজের সেটিংস পর্দাও আছে, আর সেটাই রোজকার জায়গা।
 * এই পর্দাটা আলাদা কারণে: নতুন কোম্পানি চালু করার সময় কেউ একবার বসে
 * পুরো সিস্টেমটা নিজের ব্যবসার মতো করে নেয় — তখন আটটা মডিউলের আটটা
 * পর্দা ঘুরে বেড়ানো অর্থহীন।
 *
 * এখানে কোনো মডিউলের নাম লেখা নেই, আর কখনো থাকবে না (সেকশন ১৯.৭):
 * মডিউল যা ঘোষণা করে সেটাই দেখায়। নতুন মডিউল যোগ হলে তার সুইচগুলো
 * নিজে থেকেই এখানে আসে — আর সেটাই "কোর না ছুঁয়ে নতুন মডিউল" কথাটার
 * মানে।
 */
class ControlPanelController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly SettingsService $settings,
        private readonly ModuleRegistry $registry,
        private readonly MenuBuilder $menu,
        private readonly MenuSwitches $switches,
        private readonly ControlPanelTabs $tabs,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:system_admin.settings.manage')];
    }

    /**
     * ট্যাব ধরে — এক পাতায় সবটা নয়।
     *
     * ── কেন, ৩০ আগস্ট ২০২৬ ──────────────────────────────────────────
     * মালিকের কথা: *"এত লম্বা জিনিস Ctrl+F কইরা খুঁইজা বাইর করতে হবে
     * না, প্রত্যেকটা জিনিস আলাদা আলাদা রাখ।"*
     *
     * আগে তিপ্পান্নটা সুইচ একটা পাতায় ছিল, আর সাথে এখন যোগ হচ্ছে
     * একশোর বেশি মেনু সারি — এক পাতায় দেড়শো সুইচ মানে কেউ কিছু
     * খুঁজে পায় না, তাই কেউ কিছু বদলায়ও না।
     */
    public function edit(Request $request): View|RedirectResponse
    {
        $tab = is_string($request->query('tab')) ? $request->query('tab') : ControlSubjects::PREFIX.ControlSubjects::ALL[0];

        // ⓘ মডিউল চালু/বন্ধের জায়গা এখন একটাই — কোম্পানির মডিউল (তালা সহ)
        if ($tab === 'switches') {
            return redirect()->route('system_admin.module.companies');
        }

        // ⭐ বিষয় ধরে ([[ControlSubjects]]; মালিক, ২৪ নভেম্বর ২০২৬) — বাকি ঠিকানা (মডিউল, মোবাইল, সুইচ) আগের পাতাতেই খোলে
        if (ControlSubjects::fromTab($tab) !== null) {
            return $this->subjects($request, $tab);
        }

        return view('system_admin::control-panel.edit', [
            'menu' => $this->menu->forUser($request->user()),
            'tab' => $tab,
            'tabs' => $this->tabs->all(),

            /*
             * ⭐ মডিউল-পেরোনো ট্যাব হলে **কেবল সেই ট্যাবের সারিগুলো**।
             *
             * ⓘ ব্লেড একটাই লুপ চালায় (`$modules`), তাই এখানে ঠিক
             * জিনিসটা ভরে দিলে পর্দার কোনো নতুন শাখা লাগে না — আর
             * দুইটা শাখা মানে একদিন একটায় বদল, অন্যটায় নয়।
             *
             * ⚠️ সারিগুলো এখানেও **একই সেটিং**, কপি নয়: একই চাবি, একই
             * `settings->get()`। তাই এক দরজায় বদলালে অন্য দরজাতেও
             * বদলায় — মালিকের "সেটিংস এক জায়গায়" নিয়মটা অক্ষত।
             */
            'modules' => in_array($tab, $this->tabs->crossTabs(), true)
                ? $this->crossTab($tab)
                : $this->byModule(),

            /*
             * এই ট্যাবের গাছটুকুই — গোটা গাছ নয়।
             *
             * ── কেন, ৩০ আগস্ট ২০২৬ ─────────────────────────────
             * প্রথমে সবটা এক ট্যাবে ছিল, আর পাতাটা দাঁড়াল **৮,৮৯২
             * পিক্সেল** লম্বা — একশো বিয়াল্লিশটা সারি একসাথে।
             * ট্যাব বানানোর কারণটাই ছিল ওই লম্বা পাতা, তাই ওটা
             * থেকে গেলে কাজটার কোনো মানে থাকত না।
             *
             * এখন প্রথম ট্যাবে কেবল মডিউলগুলো (আটটা সারি, এক
             * নজরে), আর প্রতিটা মডিউলের মেনু তার নিজের ট্যাবে —
             * তার ঘোষিত সেটিংসের ঠিক পাশে, কারণ দুইটাই একই
             * মডিউলের কথা।
             */
            'tree' => $this->treeFor($tab),
            'settings' => $this->settings,

            /*
             * কোন সুইচ এখন চালু — পর্দার Alpine-এর জন্য।
             *
             * সার্ভার থেকেই দেওয়া হয়, কারণ ব্লেডের ভেতরে প্রতিটা
             * চেকবক্সে আলাদা করে বসালে একই প্রশ্ন একশোবার জিজ্ঞেস করা
             * হত, আর মডিউল-স্তরের অবস্থাটা সারির ভেতর থেকে জানার
             * উপায়ই থাকত না।
             */
            'switchState' => $this->switchState(),

            // ⭐ কে কবে কোন সুইচ বদলালেন — সিস্টেম পর্দার নকশা §১, ১০ অক্টোবর ২০২৬ ([[history()]])
            'history' => $this->history(),
        ]);
    }

    /**
     * ⭐ এক বিষয়ের সেটিং, মডিউল ধরে বাক্সে; খোঁজা বা ছাঁকনি দিলে সব বিষয় জুড়ে। ⓘ ফর্মে কেবল যা আঁকা হয়েছে তাই যায় (`scope[]`) — সংরক্ষণের
     * দরজা, তালা, দ্বিতীয় অনুমোদন আর সংখ্যার নিয়ম [[update()]]-এই, একটুও বদলায়নি।
     */
    private function subjects(Request $request, string $tab): View
    {
        $text = fn (string $key): string => is_string($request->query($key)) ? trim(PhoneInput::text($request, $key)) : '';
        [$q, $module, $level, $sort] = [mb_strtolower($text('q')), $text('module'), $text('level'), $text('sort')];
        $everywhere = $q !== '' || $module !== '' || $level !== '';
        $signed = app(SignedSettings::class);
        $changed = Setting::query()->where(fn ($w) => $w->where('company_id', CompanyContext::id())->orWhereNull('company_id'))
            ->get(['key', 'updated_at'])->groupBy('key')->map(fn ($rows) => $rows->max('updated_at'));

        $rows = [];
        foreach ($this->settings->definitions() as $key => $definition) {
            $subject = ControlSubjects::of($key, $definition);

            if ($subject === null || self::ownedByThePrintScreen($definition) || (! $everywhere && ControlSubjects::PREFIX.$subject !== $tab)) {
                continue;
            }

            $label = __((string) $definition['label']);
            $row = [...$definition, 'key' => $key, 'text' => $label, 'subject' => $subject,
                'per_branch' => (bool) ($definition['per_branch'] ?? false), 'signed' => $signed->guards($key),
                'product' => $this->settings->isProductWide($key), 'changed' => $changed[$key] ?? null];

            if (($q !== '' && ! str_contains(mb_strtolower($label.' '.$key), $q))
                || ($module !== '' && $definition['module'] !== $module)
                || ($level !== '' && ! ($row[$level] ?? false))) {
                continue;
            }

            $rows[] = [...$row, 'value' => $this->settings->get($key), 'choices' => $this->choices($definition)];
        }

        $rows = collect($rows);
        $rows = match ($sort) {
            'name' => $rows->sortBy('text', SORT_NATURAL | SORT_FLAG_CASE)->values(),
            'changed' => $rows->sortByDesc(fn (array $r) => $r['changed']?->getTimestamp() ?? 0)->values(),
            default => $rows->sortBy(fn (array $r) => array_search($r['subject'], ControlSubjects::ALL, true))->values(),
        };

        $this->offerAsAFile($rows);

        $labels = collect($this->registry->all())->mapWithKeys(fn ($m) => [$m->code => $m->label()])->all();
        $used = collect($this->settings->definitions())->filter(fn (array $d, string $k) => ControlSubjects::of($k, $d) !== null)->pluck('module')->unique()->all();

        return view('system_admin::control-panel.subjects', [
            'menu' => $this->menu->forUser($request->user()),
            'tab' => $tab,
            'tabs' => $this->tabs->all(),
            'everywhere' => $everywhere,
            'boxes' => $rows->groupBy('module'),
            'total' => $rows->count(),
            'moduleLabels' => $labels,
            'settings' => $this->settings,
            'history' => $this->history(),
            'facets' => Facets::panel([
                Facets::pick('module', __('system_admin::module_board.module'), array_intersect_key($labels, array_flip($used))),
                Facets::pick('level', __('system_admin::control.level'), [
                    'per_branch' => __('system_admin::control.level_branch'),
                    'signed' => __('system_admin::control.level_signed'),
                    'product' => __('system_admin::control.level_product'),
                ]),
            ]),
        ]);
    }

    /**
     * বাছাইয়ের ঘরের মান => পর্দার নাম। ⓘ নাম ঘোষণার `option_label` থেকে, না থাকলে কাগজের মাপের নিজের নাম ([[PaperSize]]);
     * আগে এই পর্দায় "served" বা "on_expiry" কাঁচা বসত (৩১ ডিসেম্বর ২০২৬)।
     *
     * @param  array<string, mixed>  $definition
     * @return array<string, string>|null
     */
    private function choices(array $definition): ?array
    {
        if (empty($definition['options'])) {
            return null;
        }

        $options = is_callable($definition['options']) ? call_user_func($definition['options']) : $definition['options'];

        if (! array_is_list($options)) {
            return array_map(fn ($name): string => is_string($name) ? (string) __($name) : (string) $name, $options);
        }

        $named = [];
        foreach ($options as $option) {
            $option = (string) $option;
            if (isset($definition['option_label'])) {
                $named[$option] = (string) __($definition['option_label'].$option);

                continue;
            }
            try {
                $named[$option] = PaperSize::of($option)->label();
            } catch (\InvalidArgumentException) {
                $named[$option] = $option;
            }
        }

        return $named;
    }

    /** নামানো ফাইলে এখন যা দেখা যাচ্ছে — বিষয়, মডিউল, নিয়ন্ত্রণ, মান, শেষ বদল */
    private function offerAsAFile(Collection $rows): void
    {
        $export = app(ListExport::class);

        if (! $export->wanted()) {
            return;
        }

        $columns = array_map(fn (string $key) => ['key' => $key, 'label' => __('system_admin::control.col_'.$key), 'render' => null],
            ['subject', 'module', 'setting', 'level', 'value', 'changed']);
        $export->describe(['title' => __('system_admin::menu.control_panel')]);
        $export->capture($columns, $rows, fn (array $r, array $col) => match ($col['key']) {
            'subject' => __('system_admin::control.subject.'.$r['subject']),
            'module' => $this->registry->get($r['module'])?->label() ?? $r['module'],
            'setting' => $r['text'],
            'level' => implode(', ', array_filter([$r['per_branch'] ? __('system_admin::control.level_branch') : null,
                $r['signed'] ? __('system_admin::control.level_signed') : null, $r['product'] ? __('system_admin::control.level_product') : null])),
            'value' => is_bool($r['value']) ? __('system_admin::control.value_'.($r['value'] ? 'on' : 'off')) : (is_scalar($r['value']) ? (string) ($r['choices'][(string) $r['value']] ?? $r['value']) : ''),
            default => $r['changed'] !== null ? DateFormat::spoken($r['changed']) : '',
        });
    }

    /**
     * ⭐ বদলের ইতিহাস — সিস্টেম পর্দার নকশা §১, ১০ অক্টোবর ২০২৬: *"বদলের ইতিহাস (কে কবে কোন সুইচ বদলালেন)"*।
     *
     * ⓘ নতুন কিছু লেখা হয় না: প্রতিটা সেটিং-বদল আগেই নিরীক্ষায় বসে ([[IsAudited]] → `audit_trails` + ঘরের বদল) — এখানে
     * কেবল এই কোম্পানির শেষ বিশটা পড়া। ⓘ চাবি সেটিং-সারি থেকে (ডিফল্টে ফেরালে সারি নেই — তখন তৈরির সময়ের `key`), নাম
     * ঘোষণা থেকে, পর্দার ভাষায়।
     *
     * @return list<array{when: Carbon, who: ?string, label: string, from: ?string, to: ?string, self: bool}>
     */
    private function history(): array
    {
        $definitions = $this->settings->definitions();

        $trails = AuditTrail::query()
            ->where('auditable_type', Setting::class)
            ->with(['changes', 'user'])
            ->latest('id')
            ->limit(20)
            ->get();

        $keys = Setting::query()->whereIn('id', $trails->pluck('auditable_id'))->pluck('key', 'id');

        // ⭐ মালিক নিজে চেয়ে নিজে অনুমোদন দিলে দাগ — অনুমোদনের অডিট-সারি বলে কোন সারিটা তার ([[SignedSettings::sign()]])
        $own = AuditFieldChange::query()
            ->where('field', SignedSettings::ROW)
            ->whereIn('new_value', $trails->pluck('id')->map(fn ($id) => (string) $id))
            ->whereIn('audit_trail_id', AuditTrail::query()
                ->where('auditable_type', SettingChange::class)
                ->where('action', SignedSettings::OWN)->select('id'))
            ->pluck('new_value')->map(fn ($id) => (int) $id)->all();

        return $trails->map(function (AuditTrail $trail) use ($definitions, $keys, $own): array {
            $value = $trail->changes->firstWhere('field', 'value');
            $key = (string) ($keys[$trail->auditable_id] ?? $trail->changes->firstWhere('field', 'key')?->new_value ?? '');
            $label = isset($definitions[$key]['label']) ? __((string) $definitions[$key]['label']) : $key;

            return [
                'when' => $trail->created_at,
                'who' => $trail->user?->name,
                'label' => $label !== '' ? $label : '—',
                // ⓘ "চালু/বন্ধ" কেবল টিকের সেটিংয়ে; সংখ্যার 0 মানে 0 (অডিট, ২৫ নভেম্বর ২০২৬)
                'tick' => ($definitions[$key]['type'] ?? null) === 'boolean',
                'from' => $value?->old_value,
                'to' => $value?->new_value,
                'self' => in_array((int) $trail->id, $own, true),
            ];
        })->all();
    }

    /**
     * এই ট্যাবে যতটুকু গাছ দেখানো হবে — মডিউলের নিজেরটুকু।
     *
     * @return list<array<string, mixed>>
     */
    private function treeFor(string $tab): array
    {
        $tree = $this->switches->tree();

        return array_values(array_filter($tree, fn (array $m) => $m['code'] === $tab));
    }

    /**
     * প্রতিটা সুইচের বর্তমান অবস্থা — কী => সত্য/মিথ্যা।
     *
     * @return array<string, bool>
     */
    private function switchState(): array
    {
        $state = [];

        foreach ($this->switches->tree() as $module) {
            /*
             * ⭐ অপরিহার্য মডিউল সবসময় চালু — ২৪ সেপ্টেম্বর ২০২৬।
             *
             * ⚠️ পর্দায় ভিতরের ভাগগুলো `x-show="on[key]"` দিয়ে দেখানো
             * হয়। ⛔ কোনো ডাটাবেসে চাবিটা আগে থেকেই `false` বসে থাকলে
             * প্রশাসনের **ভিতরের সব সুইচ উধাও** হয়ে যেত — অথচ সার্ভার
             * ঐ চাবিটা আর মানেই না ([[RefuseSwitchedOffScreens]])।
             *
             * ⓘ অর্থাৎ পর্দা আর সার্ভার দুই কথা বলত, আর পর্দাটাই হত
             * মিথ্যাবাদী।
             */
            $state[$module['key']] = ($module['essential'] ?? false)
                || (bool) $this->settings->get($module['key'], true);

            foreach ($module['groups'] as $group) {
                $state[$group['key']] = (bool) $this->settings->get($group['key'], true);
            }
        }

        return $state;
    }

    /**
     * একটা মডিউল-পেরোনো ট্যাবের সারিগুলো — মডিউল ধরে সাজানো।
     *
     * ── ⭐ সারিগুলো পুরনো জায়গা থেকে **সরে না** ──────────────────────
     * মালিকের সিদ্ধান্ত ছাপার সেটিংস নিয়ে: *"দুই জায়গায়"*। ⓘ যিনি
     * আজ ক্রয়ের ট্যাবে গিয়ে ছাপার সুইচটা বদলান, তিনি কাল ওটা না পেলে
     * ভাবতেন জিনিসটা চলে গেছে।
     *
     * ⚠️ তাই এটা কোনো **সরানো** নয়, দ্বিতীয় একটা **দরজা** — একই সারি,
     * একই চাবি, কেবল আরেকটা পথ। দুইটা কপি নয় বলে একটা বদলালে অন্যটাও
     * বদলায়।
     *
     * @return list<array<string, mixed>>
     */
    private function crossTab(string $tab): array
    {
        $definitions = $this->settings->definitions();
        $modules = [];

        foreach ($this->registry->all() as $module) {
            $items = [];

            foreach ($definitions as $key => $definition) {
                if ($definition['module'] !== $module->code) {
                    continue;
                }

                if (($definition['menu'] ?? false) || ($definition['tab'] ?? null) !== $tab) {
                    continue;
                }

                // ⛔ ছাপার পর্দার ঘর এখানে নয় ([[ownedByThePrintScreen()]]) — ec, Core লাইন-নিরীক্ষা, ১৫ অক্টোবর ২০২৬
                if (self::ownedByThePrintScreen($definition)) {
                    continue;
                }

                $items[] = [...$definition, 'key' => $key, 'value' => $this->settings->get($key)];
            }

            if ($items === []) {
                continue;
            }

            /*
             * ⓘ মডিউলের নামটা রাখা হয় — একই ট্যাবে ক্রয় আর বিক্রয়ের
             * সুইচ পাশাপাশি থাকলে কোনটা কোথাকার তা না বললে বিভ্রান্তি
             * হত, বিশেষ করে যখন দুইটার নাম প্রায় এক ("সরাসরি ক্রয়" আর
             * "সরাসরি বিক্রয়")।
             */
            $modules[] = [
                'code' => $module->code,
                'label' => $module->label(),
                'groups' => [$tab => $items],
            ];
        }

        return $modules;
    }

    public function update(Request $request): RedirectResponse
    {
        /*
         * পুরো অ্যারেটা একবারে — input('settings.'.$key) দিয়ে নয়।
         *
         * সেটিং-এর কী-তে ডট আছে ("accounts.backdate_days"), আর Laravel-এর
         * input() ডটকে পথ ধরে নেয়। Accounts-এর সেটিংস পর্দায় ঠিক এই
         * ভুলটাই ছিল: প্রতিটা মান null আসত আর কিছুই সেভ হত না, নীরবে।
         *
         * @var array<string, mixed> $submitted
         */
        $submitted = (array) $request->input('settings', []);

        /*
         * এই পাঠানোয় কোন সুইচগুলো সত্যিই ছিল।
         *
         * ── কেন এটা ছাড়া সর্বনাশ হয়, ৩০ আগস্ট ২০২৬ ──────────────────
         * নিচের লুপটা "চেকবক্স অনুপস্থিত" মানে "বন্ধ" ধরে, আর এক পাতার
         * ফর্মে সেটা ঠিক ছিল — সব সুইচ ওই এক পাতাতেই থাকত।
         *
         * ট্যাব আসার পর একটা পাঠানোয় কেবল একটা ট্যাবের ঘরগুলো থাকে।
         * নিয়মটা না বদলানোয় **হিসাব ট্যাবে একটা সুইচ বদলে সংরক্ষণ
         * করতেই অন্য ছয় মডিউলের ৩৪টা সেটিং নীরবে বন্ধ হয়ে গেল** —
         * বিক্রয়ের বাকির সীমা, ক্রয়ের দর-মিলকরণ, মজুদের ব্র্যান্ড,
         * সবকটা। পর্দায় কোনো ভুল দেখায়নি; কেবল "৩৫টি সুইচ বদলেছে"
         * লেখাটা সত্যি কথাটাই বলছিল, আর আমরা পড়িনি।
         *
         * তাই এখন ফর্ম নিজেই বলে দেয় সে কোন কী-গুলো বহন করছে
         * (`scope[]`), আর তার বাইরের কিছু ছোঁয়া হয় না।
         *
         * ── আর খালি হলে কিছুই নয় ───────────────────────────────────
         * পুরনো কোনো পাতা যদি `scope[]` ছাড়াই আসে, কিছুই সংরক্ষণ হয় না।
         * "কিছু সেভ হলো না" ব্যবহারকারী সাথে সাথে দেখতে পান; "৩৪টা
         * সেটিং নীরবে বন্ধ" কেউ মাসের পর মাস দেখেন না।
         *
         * @var array<string, true> $scope
         */
        $scope = array_fill_keys(array_map('strval', (array) $request->input('scope', [])), true);

        // ⛔ নিজের পর্দায় বদলানো সেটিং (`owned_by`) — `scope[]` বা `settings[]`-এ এলে পুরো অনুরোধ ফেরে, কোথায় বদলায় তা লিখে ([[OwnedSettings]])
        if (($refusal = OwnedSettings::refusal($this->settings->definitions(), [...array_keys($scope), ...array_keys($submitted)])) !== null) {
            return back()->withInput()->withErrors(['settings' => $refusal]);
        }

        $changed = 0;
        $refused = [];
        $superAdminOnly = [];
        $signed = app(SignedSettings::class);
        $waiting = [];
        $blocked = [];

        /*
         * ⛔ সংখ্যার ঘর আগে যাচাই, কিছু বসানোর আগেই — পুনঃনিরীক্ষা, ৯ অক্টোবর ২০২৬।
         *
         * ⚠️ আগে যা লেখা হত তাই বসত: "10,000" টেক্সট হয়ে জমত, আর অনুমোদনের ইঞ্জিনের
         * `bccomp()` ঐ লেখায় ভেঙে প্রতিটা অনুমোদন থামিয়ে দিত। ⭐ এখন কমা আর বাংলা অঙ্ক
         * সরিয়ে সংখ্যা বসে ([[PlainNumber]]); সংখ্যাই না হলে কিছুই বসে না, আর পাতায় ঘরের
         * নাম লেখা আসে — অর্ধেক বসানো ফর্মের চেয়ে পুরোটা ফেরত ভালো।
         */
        $notNumbers = [];

        foreach ($this->settings->definitions() as $key => $definition) {
            $raw = $submitted[$key] ?? null;

            if (isset($scope[$key]) && ($definition['type'] ?? null) === 'number'
                && $raw !== null && trim((string) (is_scalar($raw) ? $raw : 'x')) !== '' && PlainNumber::from($raw) === null) {
                $notNumbers[] = __($definition['label']);
            }

            // ⛔ পূর্ণসংখ্যার ঘরেও — ভগ্নাংশ, ঋণাত্মক, লেখা বা তালিকা এলে পুরো ফর্ম ফেরে (১৪ অক্টোবর ২০২৬)
            if (isset($scope[$key]) && ($definition['type'] ?? null) === 'integer'
                && $raw !== null && trim((string) (is_scalar($raw) ? $raw : 'x')) !== '' && PlainNumber::wholeFrom($raw) === null) {
                $notNumbers[] = __($definition['label']);
            }
        }

        if ($notNumbers !== []) {
            return back()->withInput()->withErrors(['settings' => __('system_admin::validation.setting_not_a_number', [
                'settings' => implode('; ', $notNumbers),
            ])]);
        }

        $changed += $this->saveMenuSwitches($scope, $submitted);

        foreach ($this->settings->definitions() as $key => $definition) {
            if (! isset($scope[$key])) {
                continue;
            }

            /*
             * মেনুর সুইচগুলো উপরে হয়ে গেছে ([[saveMenuSwitches()]])।
             *
             * ওরাও `scope[]`-এ থাকে, তাই এই লুপটা ওদের দ্বিতীয়বার
             * ছুঁত — একই বদল দুইবার গোনা হত, আর ব্যবহারকারী "২টি সুইচ
             * বদলেছে" পড়ে খুঁজতেন দ্বিতীয়টা কী।
             */
            if ($definition['menu'] ?? false) {
                continue;
            }

            /*
             * ⛔ ছাপার নকশার তালিকা (json) এই ফর্ম থেকে বসে না — ec, Core লাইন-নিরীক্ষা, ১৫ অক্টোবর ২০২৬।
             * ⓘ হাতে বানানো `scope[]`-এ চাবিটা এলে লেখার ঘরের টেক্সট json-এর জায়গায় বসত, আর ছাপার কোড তালিকা
             * চেয়ে টেক্সট পেয়ে ভাঙত। ঘরগুলো কেবল ছাপার পর্দার ([[PrintControlController]])।
             */
            if (self::ownedByThePrintScreen($definition)) {
                continue;
            }

            // ⓘ নিজের পর্দায় বদলায় (`owned_by`) — হাতে বানানো `scope[]`-এও এখানে নয় (a6, ২১ অক্টোবর ২০২৬)
            if (isset($definition['owned_by'])) {
                continue;
            }

            $raw = $submitted[$key] ?? null;

            $value = match ($definition['type']) {
                // চেকবক্স না দেখালে ব্রাউজার কিছুই পাঠায় না, তাই
                // অনুপস্থিতিই "বন্ধ"
                'boolean' => filter_var($raw, FILTER_VALIDATE_BOOLEAN),
                // ⛔ ভুল লেখা উপরে থেমেছে; এখানে কেবল শুদ্ধ পূর্ণসংখ্যা ([[PlainNumber::wholeFrom()]])
                'integer' => $raw === null || $raw === '' ? null : PlainNumber::wholeFrom($raw),
                // ⭐ "১০,০০০" → "10000"; খালি মানে "যা ছিল তাই থাক" ([[SettingsController]]-এর মতো)
                'number' => PlainNumber::from($raw),

                /*
                 * ⛔ বাছাইয়ের ঘরে তালিকার বাইরের কিছু নয় — ২৯ সেপ্টেম্বর ২০২৬।
                 *
                 * ⓘ এই পর্দা বাছাইয়ের ঘরে মানের বদলে **ক্রমিক নম্বর**
                 * পাঠাত (`0`, `1`…) — আর সেটাই বসে যেত: কাগজের মাপ `a4`
                 * থেকে `0`। ⚠️ মডিউলের ট্যাব থাকতে ক্ষতিটা এক মডিউলে
                 * আটকে থাকত; এখন সব ভাঁজ এক ফর্মে, তাই যেকোনো সংরক্ষণে
                 * সাতাশটা ঘর নষ্ট হত। ঘরটা সারানো হয়েছে
                 * ([[partials/settings]]); এই পাহারা পুরনো খোলা পাতার জন্য —
                 * অচেনা মান এলে "যা ছিল তাই থাক", ঠিক [[SettingsController]]-এর মতো।
                 */
                'choice' => SettingOptions::allows($definition, $raw) ? $raw : null,
                // ⛔ লেখার ঘরে তালিকা এলে "যা ছিল তাই থাক" — আগে `(string) array`-এ ৫০০ (সেটিং লাইন-ধরে নিরীক্ষা, ১৪ অক্টোবর ২০২৬)
                default => is_scalar($raw) || $definition['type'] === 'json' ? $raw : null,
            };

            if ($value === null) {
                continue;
            }

            /*
             * ⛔ তালিকা আছে এমন **যেকোনো** ঘরে তালিকার বাইরের কিছু নয় — ৩ অক্টোবর ২০২৬।
             *
             * ⓘ লাইভে মালিক বিক্রয় ট্যাব দুইবার সংরক্ষণ করলেন (১৩:৩২ কোম্পানি ৪, ১৪:০৮
             * কোম্পানি ৫), আর প্রতিবার ~১৮টা বাছাইয়ের সারিতে `"0"` বসল — কাগজের মাপ, ছাপার
             * নকশা, সইয়ের সংখ্যা, মার্জিনের নিয়ম। ⛔ অচেনা নকশা মানে চলতি কাগজ, তাই মালিকের
             * বাছা নকশাগুলো নীরবে ছাপা বন্ধ হলো। কারণ: লাইভের পাতা তালিকার **ক্রমিক নম্বর**
             * পাঠাত, আর এই লুপ `default => $raw` দিয়ে সেটাই বসাত।
             *
             * ⚠️ উপরের `choice` শাখাটা কেবল `choice` ধরনের — কিন্তু তালিকা `select`
             * (`promotion.combines_default`) আর লেখার ধরনেও আসে (`sales.price_policy`,
             * `company.date_format`)। ⓘ তাই ছাঁকনিটা ধরন দেখে নয়, **তালিকা দেখে**; আর
             * অচেনা মান মানে "যা ছিল তাই থাক" — পুরনো খোলা পাতা থেকে এলেও।
             */
            if (! SettingOptions::allows($definition, $value)) {
                continue;
            }

            /*
             * ⭐ টেক্সট ধরে তুলনা, কড়া নয় — ২৯ সেপ্টেম্বর ২০২৬।
             *
             * ⓘ ডিফল্ট সংখ্যা (`5000`), আর ফর্ম পাঠায় স্ট্রিং (`'5000'`)।
             * ⛔ কড়া তুলনায় প্রতিটা সংরক্ষণে এমন প্রতিটা ঘর "বদলেছে" ধরা
             * হত — সব ভাঁজ এক ফর্মে বলে একটা সুইচ টিপলেই দশটা সারি বসত,
             * আর সুপার-অ্যাডমিনের ঘর থাকলে অকারণে "বদলানো গেল না" লেখা
             * আসত। ⓘ নিয়মটা [[SettingsController::asStored()]]-এর আয়না:
             * সবই টেক্সট কলামে যায়।
             */
            if ($this->asStored($this->settings->get($key)) === $this->asStored($value)) {
                continue;
            }

            /*
             * ⛔ কেবল সুপার অ্যাডমিনের সুইচ — ২৬ সেপ্টেম্বর ২০২৬।
             *
             * ⓘ নিয়মটা [[SettingsService::mayChange()]]-এ। ⚠️ বাদ পড়াটা
             * নীরব নয়: `refused` তালিকায় নাম ওঠে, আর পাতায় লেখা আসে কোনটা
             * বদলানো গেল না।
             */
            if (! $this->settings->mayChange($key, $request->user())) {
                $superAdminOnly[] = __($definition['label']);

                continue;
            }

            /*
             * যে পর্দায় কাগজ আছে সেটা আড়াল করতে দেওয়া হয় না।
             *
             * সুইচ বন্ধ করলে মেনু থেকে সারিটা উধাও হয়। যে কোম্পানির
             * দশটা অর্ডার ঝুলে আছে তার অর্ডার-পর্দা কেউ বন্ধ করে দিলে
             * ওই দশটা কাগজের আর কোনো দরজা থাকত না — অথচ সেগুলো বাতিলও
             * হয়নি, শেষও হয়নি। তাই খালি পর্দাই কেবল আড়াল করা যায়।
             *
             * মডিউলের নাম কোরে নেই: ক্লাসটা module.php বলে দেয় ('holds'),
             * কোর শুধু গুনে দেখে (১৯.৭)।
             */
            $holds = $definition['holds'] ?? null;

            if ($value === false && $holds !== null && $holds::query()->exists()) {
                $refused[] = __($definition['label']);

                continue;
            }

            /* ⭐ জরুরি সেটিং — সরাসরি নয়, অন্য কারও অনুমোদনের অপেক্ষায়; অনুমোদন দেওয়ার কেউ না থাকলে আটকে যায় (কন্ট্রোল প্যানেলের পরিকল্পনা, দফা ৭ — অনুমোদন, বাকির সীমা আর বেতনের সেটিং বদলালে দ্বিতীয় সই; [[SignedSettings]]) */
            if ($signed->guards($key)) {
                if ($signed->propose($key, $value, $request->user())) {
                    $waiting[] = $signed->labelOf($key);
                } else {
                    $blocked[] = $signed->labelOf($key);
                }

                continue;
            }

            $this->settings->set($key, $value);
            $changed++;
        }

        if ($waiting !== [] || $blocked !== []) {
            session()->flash('setting_waits', array_filter([
                $waiting !== [] ? __('system_admin::settings.change_waits', ['names' => implode(', ', $waiting)]) : null,
                $blocked !== [] ? __('system_admin::settings.change_blocked', ['names' => implode(', ', $blocked)]) : null,
            ]));
        }

        if ($superAdminOnly !== []) {
            return back()
                ->with('saved', trans_choice(
                    'system_admin::message.switches_saved',
                    $changed,
                    ['count' => $changed],
                ))
                ->withErrors(['settings' => __('system_admin::validation.super_admin_only_switch', [
                    'switches' => implode('; ', $superAdminOnly),
                ])]);
        }

        if ($refused !== []) {
            return back()
                ->with('saved', trans_choice(
                    'system_admin::message.switches_saved',
                    $changed,
                    ['count' => $changed],
                ))
                ->withErrors(['settings' => __('system_admin::validation.screen_holds_records', [
                    'screens' => implode('; ', $refused),
                ])]);
        }

        return back()->with('saved', trans_choice(
            'system_admin::message.switches_saved',
            $changed,
            ['count' => $changed],
        ));
    }

    /**
     * একটা মান টেক্সট কলামে যেভাবে বসত — তুলনার জন্য।
     *
     * ⓘ তালিকা/json মান `(string)`-এ ভাঙত, তাই json করে তুলনা।
     */
    private function asStored(mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? '1' : '0',
            is_array($value), is_object($value) => (string) json_encode($value),
            default => (string) $value,
        };
    }

    /**
     * মডিউল, গ্রুপ ও মেনু সারির সুইচগুলো সংরক্ষণ।
     *
     * ── কেন আলাদা করে, ঘোষিত সেটিংসের সাথে নয় ───────────────────────
     * এই কী-গুলো কোনো মডিউল ঘোষণা করে না — নিয়ম ধরে তৈরি
     * ([[MenuSwitches]])। তাই `definitions()` ওদের চেনে না, আর উপরের
     * লুপটা ওদের ছুঁতেই পারত না।
     *
     * ── কেন কেবল যে ট্যাবটা পাঠানো হয়েছে ───────────────────────────
     * ফর্মটা একটা ট্যাবের সুইচগুলোই পাঠায়। সব সুইচের উপর দিয়ে গেলে
     * অন্য ট্যাবের চেকবক্সগুলো "অনুপস্থিত" মানে "বন্ধ" হয়ে যেত —
     * অর্থাৎ একটা ট্যাব সেভ করলে বাকি সব বন্ধ হয়ে যেত, নীরবে।
     *
     * তাই একটা লুকানো ঘর (`scope[]`) বলে দেয় এই পাঠানোয় কোন কী-গুলো
     * ছিল, আর কেবল ওগুলোই দেখা হয়।
     *
     * @param  array<string, true>  $scope
     * @param  array<string, mixed>  $submitted
     */
    private function saveMenuSwitches(array $scope, array $submitted): int
    {
        if ($scope === []) {
            return 0;
        }

        /*
         * ঘোষিত সুইচ এখানে ছোঁয়া হয় না — নিচের লুপটাই ওগুলো করে।
         *
         * ── কেন, ৩০ আগস্ট ২০২৬ ─────────────────────────────────────
         * কিছু মেনু সারি নিজের ঘোষিত সুইচ ব্যবহার করে
         * ([[MenuSwitches::forItem()]]), আর সেই ঘোষণায় `holds` থাকতে
         * পারে — "এই পর্দায় কাগজ থাকলে আড়াল করতে দিও না"।
         *
         * প্রথমে এই মেথডটা ওগুলোও লিখত, আর যেহেতু সে **আগে** চলে,
         * সুইচটা বসে যেত পাহারাটা কোনোদিন দেখার আগেই। দশটা ঝুলন্ত
         * অর্ডার নিয়ে অর্ডার-পর্দা দিব্যি আড়াল হয়ে যেত, আর ওই দশটা
         * কাগজের আর কোনো দরজা থাকত না।
         */
        $definitions = $this->settings->definitions();

        $known = [];

        /*
         * ⭐ অপরিহার্য মডিউলের সুইচটা এখান থেকে বসে না — ২৪ সেপ্টেম্বর ২০২৬।
         *
         * ⓘ মালিকের নির্দেশ: *"সিস্টেম এডমিন বাই ডিফল্ট কোনোভাবে বন্ধ
         * হবে না। একটা লক করে দিও।"*
         *
         * ── ⚠️ কেন পর্দায় তালা আঁকাই যথেষ্ট নয় ──────────────────────
         * ⛔ ফর্মটা যে কেউ বদলে পাঠাতে পারেন (`scope[]`-এ নামটা বসিয়ে)।
         * ⓘ পর্দায় চেকবক্সটা না থাকলেও সার্ভার ঐ চাবিটা লিখে ফেলত, আর
         * তারপর গোটা প্রশাসন মডিউলটাই ৪০৪ — ফেরার পথ ছাড়া।
         *
         * ⭐ তাই চাবিটা `$known`-এই ঢোকে না, আর নিচের লুপ অচেনা চাবি
         * নীরবে ফেলে দেয়। ⚠️ *"বদলেছে"* গুনতিতেও ওটা আসে না, তাই
         * বার্তাটা সত্যি কথাই বলে।
         */
        foreach ($this->switches->tree() as $module) {
            // ⓘ তালাবন্ধ মডিউল (হিসাব ইত্যাদি) হাতে বানানো অনুরোধেও বন্ধ হয় না ([[ModuleBoard::LOCKED]]; মালিক, ২৪ নভেম্বর ২০২৬)
            if (! ($module['essential'] ?? false) && ! app(ModuleBoard::class)->locked($module['code'])) {
                $known[$module['key']] = true;
            }

            foreach ($module['groups'] as $group) {
                $known[$group['key']] = true;

                foreach ($group['items'] as $item) {
                    $known[$item['key']] = true;
                }
            }
        }

        $changed = 0;

        foreach (array_keys($scope) as $key) {
            /*
             * অচেনা কী নীরবে ফেলে দেওয়া হয়।
             *
             * ফর্মটা যে কেউ বদলে পাঠাতে পারেন, আর তখন যেকোনো নামে
             * একটা সেটিং বসে যেত — ব্যবস্থায় এমন সুইচ থাকত যা কোনো
             * কোড কোনোদিন পড়ে না।
             */
            if (! isset($known[$key])) {
                continue;
            }

            // ঘোষিত সুইচ — নিচের লুপের, কারণ সেখানেই `holds` পাহারাটা
            if (! ($definitions[$key]['menu'] ?? false)) {
                continue;
            }

            $value = filter_var($submitted[$key] ?? null, FILTER_VALIDATE_BOOLEAN);

            if ($this->settings->get($key, true) === $value) {
                continue;
            }

            $this->settings->set($key, $value);
            $changed++;
        }

        return $changed;
    }

    /**
     * সুইচগুলো মডিউল ও গ্রুপ অনুসারে সাজানো।
     *
     * গ্রুপের নাম মডিউলের নিজের অনুবাদ থেকে আসে
     * ("accounts::settings_group.entry"), না থাকলে একটা সাধারণ নাম —
     * কারণ কোরের এখানে জানার কথা নয় কোন মডিউলে কোন গ্রুপ আছে।
     *
     * @return list<array<string, mixed>>
     */
    private function byModule(): array
    {
        $definitions = $this->settings->definitions();

        $modules = [];

        foreach ($this->registry->all() as $module) {
            $groups = [];

            foreach ($definitions as $key => $definition) {
                if ($definition['module'] !== $module->code) {
                    continue;
                }

                // মেনুর সুইচের নিজের ছক আছে; মডিউলের কার্ডে দ্বিতীয়বার
                // দেখালে একই জিনিসের দুইটা ঘর থাকত, আর কোনটা আসল তা
                // বলা যেত না
                if ($definition['menu'] ?? false) {
                    continue;
                }

                // ⛔ ছাপার পর্দার ঘর এখানে নয় ([[ownedByThePrintScreen()]]) — ec, Core লাইন-নিরীক্ষা, ১৫ অক্টোবর ২০২৬
                if (self::ownedByThePrintScreen($definition)) {
                    continue;
                }

                // ⓘ নিজের পর্দায় বদলায় (`owned_by`) — যেমন সাপ্তাহিক ছুটি, ছুটির দিনের পর্দায় (a6, ২১ অক্টোবর ২০২৬)
                if (isset($definition['owned_by'])) {
                    continue;
                }

                // ⓘ ফাঁকা 'group' [[SettingsService::definitions()]] আগেই 'general' দিয়ে ভরে — এখানে আবার ভরা মৃত কোড
                $group = $definition['group'];

                $groups[$group][] = [
                    ...$definition,
                    'key' => $key,
                    'value' => $this->settings->get($key),
                ];
            }

            // যে মডিউল কোনো সুইচ ঘোষণা করেনি তার জন্য খালি একটা কার্ড
            // দেখানো হয় না — খালি কার্ড শুধু জায়গা নেয়
            if ($groups === []) {
                continue;
            }

            $modules[] = [
                'code' => $module->code,
                'label' => $module->label(),
                'groups' => $groups,
            ];
        }

        return $modules;
    }

    /**
     * ⛔ ছাপার পর্দার ঘর — ec, Core লাইন-নিরীক্ষা, ১৫ অক্টোবর ২০২৬।
     *
     * ⓘ ছাপার পর্দা কাগজের অংশ আর কলাম **তালিকা** হিসেবে বসায় (`print.*.parts|columns`, ধরন `json`)। ⛔ এই পাতা
     * ওগুলো লেখার ঘরে আঁকত, আর `value="{{ তালিকা }}"`-এ `htmlspecialchars()` ভেঙে "সিস্টেম প্রশাসন" ট্যাবটাই ৫০০ দিত —
     * মালিক একবার ছাপার নকশা সংরক্ষণ করলেই।
     *
     * ⚠️ কেবল `json` ধরন, গোটা `print_paper` দল নয়: ঐ দলের নকশা আর কাগজের **বাছাইয়ের** ঘরগুলো (`sales.print.design.*`,
     * `accounts.print.design.*`) এই পাতার বিক্রয়/হিসাব ট্যাবেও বাছা যায়, আর সেগুলো এক টুকরো লেখা — আঁকতে ভাঙে না।
     *
     * @param  array<string, mixed>  $definition
     */
    private static function ownedByThePrintScreen(array $definition): bool
    {
        return ($definition['type'] ?? null) === 'json';
    }
}
