<?php

declare(strict_types=1);

namespace App\Modules\Pos\Http\Controllers;

use App\Core\Engines\Print\PaperSize;
use App\Core\Services\MenuBuilder;
use App\Core\Services\SettingOptions;
use App\Core\Services\SettingsService;
use App\Core\Services\SettingsWriter;
use App\Core\Support\PhoneInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ রিটেইল সেটিং — কাউন্টারের প্রিন্টার, রসিদের মাপ, ড্রয়ার, ওজনের মেশিন, টাকার সীমা এক পর্দায়, ভাগে ভাগে
 * (মালিক, ১২ ডিসেম্বর ২০২৬; নমুনা ২, পর্দা ৬: "সব ডিভাইসের সেটিং")।
 *
 * ⓘ ঘরগুলো POS মডিউলের ঘোষিত সেটিং, আর `owned_by` => এই পর্দা — তাই সেটিংসের পাতা এগুলো আর আঁকে না, হাতে পাঠালে ফেরায়
 * ([[OwnedSettings]]); এক ঘর দুই পাতা থেকে বদলায় না। বসানো হয় [[SettingsWriter]] দিয়ে — সেটিংসের পাতার একই নিয়ম।
 * ⓘ যন্ত্র যা এখনো তৈরি হয়নি (লেবেল প্রিন্টার, ব্যাংকের কার্ড মেশিন ECR, কাস্টমার ডিসপ্লে) "আসছে" দাগে — ঘর নয়, কারণ
 * যে সুইচ কিছুই চালায় না সেটা মিথ্যা কথা।
 */
final class RetailSettingsController implements HasMiddleware
{
    /** ভাগ => তার ঘরগুলো (নমুনার ক্রমে) */
    public const SECTIONS = [
        'start' => ['pos.counter.start_mode'],
        'receipt' => ['pos.receipt.auto', 'pos.receipt.paper'],
        'look' => ['pos.logo.background', 'pos.bar.colour'],
        'labels' => ['pos.label.paper', 'pos.label.price', 'pos.label.code'],
        'display' => ['pos.display.hours', 'pos.display.wifi', 'pos.display.paid_seconds'],
        'drawer' => ['pos.drawer.port', 'pos.drawer.baud', 'pos.shift.drawer_limit', 'pos.shift.difference_limit'],
        // ⭐ কাউন্টারে বেচা গিফট কার্ডের মেয়াদ (CO/মালিক, ২০ ডিসেম্বর ২০২৬; [[BillGiftCards]])
        'gift' => ['pos.gift_card.valid_days'],
        'scale' => ['pos.scale.port', 'pos.scale.baud', 'pos.scale.prefix', 'pos.scale.code_digits', 'pos.scale.value', 'pos.scale.decimals'],
    ];

    /** ⭐ বারের রঙের ঘরে সাজেশনের কড়া রং (রংধনুর ক্রমে) — বাক্স থেকে যেকোনো রংও বাছা যায় */
    public const STRONG_COLOURS = [
        // লাল · গোলাপি
        '#7f1d1d', '#991b1b', '#b91c1c', '#dc2626', '#9f1239', '#be123c', '#e11d48', '#9d174d', '#be185d', '#db2777',
        // বেগুনি · নীল
        '#86198f', '#a21caf', '#c026d3', '#6b21a8', '#7e22ce', '#9333ea', '#4c1d95', '#5b21b6', '#6d28d9', '#7c3aed',
        '#312e81', '#3730a3', '#4338ca', '#1e3a8a', '#1e40af', '#1d4ed8', '#2563eb', '#0b1628', '#172554', '#0c4a6e',
        // ⭐ পাঁচটা সবুজ — Emerald · Royal Emerald · Jade · Deep Royal Green · Mint Fresh (মালিক, ২০ ডিসেম্বর ২০২৬)
        '#10b981', '#009b77', '#00a86b', '#0b7a55', '#34d399',
        // আকাশি · টিল · সবুজ
        '#075985', '#0369a1', '#0284c7', '#155e75', '#0e7490', '#0891b2', '#134e4a', '#115e59', '#0f766e', '#0d9488',
        '#064e3b', '#065f46', '#047857', '#155e4b', '#14532d', '#166534', '#15803d', '#16a34a', '#365314', '#4d7c0f',
        // হলুদাভ · কমলা · বাদামি
        '#713f12', '#854d0e', '#a16207', '#78350f', '#92400e', '#b45309', '#7c2d12', '#9a3412', '#c2410c', '#ea580c',
        // ধূসর · কালো
        '#44403c', '#57534e', '#3f3f46', '#52525b', '#1e293b', '#334155', '#475569', '#111827', '#1f2937', '#000000',
    ];

    /**
     * ⭐ "অন্য রং"-এর বড় পপআপ — পুরো রংচক্র: ৩৬টা রং (প্রতি ১০°) × ৮ গাঢ়তা, আর এক সারি ধূসর (মালিক, ১৮ ডিসেম্বর ২০২৬:
     * "অন্য রঙের পপআপটাও … মাঝখানে বড়")। ব্রাউজারের নিজের রং-বাক্স ছোট আর কোণে খোলে, বড় করা যায় না — তাই নিজেদের।
     *
     * @return list<list<string>> সারি = গাঢ়তা, কলাম = রং
     */
    public static function allColours(): array
    {
        $rows = [];
        foreach ([[100, 18], [95, 26], [90, 34], [85, 42], [80, 50], [75, 58], [70, 66], [65, 74]] as [$sat, $light]) {
            $row = [];
            for ($hue = 0; $hue < 360; $hue += 10) {
                $row[] = self::hsl($hue, $sat, $light);
            }
            $rows[] = $row;
        }
        $grey = [];
        for ($i = 0; $i < 36; $i++) {
            $v = (int) round($i * 255 / 35);
            $grey[] = sprintf('#%02x%02x%02x', $v, $v, $v);
        }
        $rows[] = $grey;

        return $rows;
    }

    private static function hsl(int $h, int $s, int $l): string
    {
        $s /= 100;
        $l /= 100;
        $c = (1 - abs(2 * $l - 1)) * $s;
        $x = $c * (1 - abs(fmod($h / 60, 2) - 1));
        $m = $l - $c / 2;
        [$r, $g, $b] = match (intdiv($h, 60)) {
            0 => [$c, $x, 0], 1 => [$x, $c, 0], 2 => [0, $c, $x], 3 => [0, $x, $c], 4 => [$x, 0, $c], default => [$c, 0, $x],
        };

        return sprintf('#%02x%02x%02x', (int) round(($r + $m) * 255), (int) round(($g + $m) * 255), (int) round(($b + $m) * 255));
    }

    /** ⓘ তৈরি হয়নি — কেবল নাম আর "আসছে" */
    public const PLANNED = ['ecr'];

    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly SettingsService $settings,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:pos.settings.manage')];
    }

    public function edit(Request $request): View
    {
        $definitions = $this->settings->definitions();
        $sections = [];

        foreach (self::SECTIONS as $section => $keys) {
            foreach ($keys as $key) {
                $definition = $definitions[$key];
                $sections[$section][] = [
                    'key' => $key,
                    'field' => 'retail-'.str_replace('.', '-', $key),
                    'label' => __((string) $definition['label']),
                    'type' => (string) $definition['type'],
                    'value' => $this->settings->get($key),
                    'options' => $this->options($key, $definition),
                ];
            }
        }

        return view('pos::settings', [
            'menu' => $this->menu->forUser($request->user()),
            'sections' => $sections,
            'planned' => self::PLANNED,
            'strongColours' => self::STRONG_COLOURS,
            'allColours' => self::allColours(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        /** @var array<string, mixed> $submitted ⓘ পুরো অ্যারে — চাবিতে ডট আছে, `input('settings.'.$key)` পথ ধরে নিত */
        $submitted = (array) $request->input('settings', []);
        // ⭐ বারের রং: 'look' (চেহারার মতো), সারির একটা কড়া রং, বা 'custom' → রঙের বাক্সের যেকোনো রং; ঠিক #rrggbb ছাড়া কিছু জমা হয় না
        if (array_key_exists('pos.bar.colour', $submitted)) {
            // ⓘ "অন্য রং" বাক্সে রং বদলালে সেটাই জেতে; নইলে পপআপে বাছা ঘর
            $custom = trim(PhoneInput::posted($request, 'bar_custom', ''));
            $custom = $custom !== '' && $custom[0] !== '#' ? '#'.$custom : $custom;
            // ⓘ ক্রম: লেখা কোড → হাতে বাছা রং (বদলালে) → সারিতে বাছা ঘর
            $pick = strtolower(PhoneInput::posted($request, 'bar_pick', ''));
            $picked = $pick !== '' && $pick !== strtolower(PhoneInput::posted($request, 'bar_pick_was', '')) ? $pick : '';
            $bar = $custom !== '' ? $custom : ($picked !== '' ? $picked : (string) $submitted['pos.bar.colour']);
            if ($bar === 'look' || preg_match('/^#[0-9a-fA-F]{6}$/', $bar) === 1) {
                $submitted['pos.bar.colour'] = strtolower($bar);
            } else {
                unset($submitted['pos.bar.colour']);
            }
        }
        $editable = array_intersect_key($this->settings->definitions(), array_flip(array_merge(...array_values(self::SECTIONS))));

        ['changed' => $changed, 'waiting' => $waiting, 'blocked' => $blocked] = app(SettingsWriter::class)->apply($editable, $submitted, $request->user()); // ⓘ সেটিংসের পাতার একই রূপ — পাহারার দাবি [[AKeySettingWaitsForASecondHandTest]] এটা খোঁজে

        $notes = array_filter([
            $waiting !== [] ? __('system_admin::settings.change_waits', ['names' => implode(', ', $waiting)]) : null,
            $blocked !== [] ? __('system_admin::settings.change_blocked', ['names' => implode(', ', $blocked)]) : null,
        ]);

        if ($notes !== []) {
            session()->flash('setting_waits', $notes);
        }

        return redirect()->route('pos.settings')->with('saved', trans_choice('system_admin::settings.saved', $changed, ['count' => $changed]));
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array<string, string>|null মান => দেখানোর নাম
     */
    private function options(string $key, array $definition): ?array
    {
        $options = SettingOptions::of($definition);

        if ($options === null) {
            return null;
        }

        $prefix = isset($definition['option_label']) ? (string) $definition['option_label'] : null;
        $out = [];

        foreach ($options as $value) {
            $out[$value] = match (true) {
                $prefix !== null => __($prefix.$value),
                // ⛔ আগে `$definition['key']` খুঁজত — সংজ্ঞায় চাবিটা থাকে না, তাই কাগজের নাম কখনো বসেনি (১৩ ডিসেম্বর ২০২৬)
                in_array($key, ['pos.receipt.paper', 'pos.label.paper'], true) => PaperSize::of($value)->label(),
                default => $value,
            };
        }

        return $out;
    }
}
