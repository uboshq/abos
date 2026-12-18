<?php

declare(strict_types=1);

namespace App\Modules\Pos\Http\Controllers;

use App\Core\Engines\Print\PaperSize;
use App\Core\Services\MenuBuilder;
use App\Core\Services\SettingOptions;
use App\Core\Services\SettingsService;
use App\Core\Services\SettingsWriter;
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
        'receipt' => ['pos.receipt.paper'],
        'look' => ['pos.logo.background', 'pos.bar.colour'],
        'labels' => ['pos.label.paper', 'pos.label.price'],
        'display' => ['pos.display.hours', 'pos.display.wifi', 'pos.display.paid_seconds'],
        'drawer' => ['pos.drawer.port', 'pos.drawer.baud', 'pos.shift.drawer_limit', 'pos.shift.difference_limit'],
        'scale' => ['pos.scale.port', 'pos.scale.baud', 'pos.scale.prefix', 'pos.scale.code_digits', 'pos.scale.value', 'pos.scale.decimals'],
    ];

    /** ⭐ বারের রঙের ঘরে সাজেশনের কড়া রং (রংধনুর ক্রমে) — বাক্স থেকে যেকোনো রংও বাছা যায় */
    public const STRONG_COLOURS = [
        '#b91c1c', '#dc2626', '#be123c', '#db2777', '#c026d3', '#9333ea', '#7c3aed', '#6d28d9', '#4338ca', '#1d4ed8',
        '#1e3a8a', '#0b1628', '#0369a1', '#0891b2', '#0f766e', '#0d9488', '#047857', '#155e4b', '#15803d', '#4d7c0f',
        '#a16207', '#b45309', '#c2410c', '#ea580c', '#9a3412', '#78350f', '#57534e', '#334155', '#1f2937', '#000000',
    ];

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
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        /** @var array<string, mixed> $submitted ⓘ পুরো অ্যারে — চাবিতে ডট আছে, `input('settings.'.$key)` পথ ধরে নিত */
        $submitted = (array) $request->input('settings', []);
        // ⭐ বারের রং: 'look' (চেহারার মতো), সারির একটা কড়া রং, বা 'custom' → রঙের বাক্সের যেকোনো রং; ঠিক #rrggbb ছাড়া কিছু জমা হয় না
        if (array_key_exists('pos.bar.colour', $submitted)) {
            $bar = (string) $submitted['pos.bar.colour'] === 'custom' ? (string) $request->input('bar_custom', '') : (string) $submitted['pos.bar.colour'];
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
