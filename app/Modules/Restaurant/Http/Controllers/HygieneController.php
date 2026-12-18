<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Services\SettingsService;
use App\Core\Support\Actor;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Modules\Restaurant\Models\HygieneCheck;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ পরিচ্ছন্নতা ও স্বাস্থ্যবিধি — HACCP-এর রোজকার খাতা (মালিক, ১৭ ডিসেম্বর ২০২৬: "শীঘ্রই" শেষ করো)।
 * ⓘ একই পাতায় লেখা আর দেখা: উপরে নতুন মাপ, নিচে দিনের খাতা। মাপের জায়গায় পাস/ফেল সীমা দেখে নিজে ঠিক হয় ([[HygieneCheck::LIMITS]]),
 *   ফেল হলে "কী করা হলো" লিখতেই হয় — খাদ্য-নিরাপত্তার পরিদর্শক ঠিক এটাই খোঁজেন।
 * ⛔ খাতা বদলানো বা মোছা যায় না — ভুল হলে নতুন মাপ; পুরনো সারি ঘষলে খাতার দাম থাকে না।
 */
class HygieneController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu, private readonly SettingsService $settings) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:restaurant.view'),
            new Middleware('can:restaurant.hygiene.record', only: ['store']),
        ];
    }

    public function index(Request $request): View
    {
        $day = $this->day($request);
        $checks = HygieneCheck::query()->with(['branch', 'checker'])
            ->whereBetween('checked_at', [$day->startOfDay(), $day->endOfDay()])
            ->when($request->boolean('failed'), fn ($q) => $q->where('passed', false))
            ->orderByDesc('checked_at')->get();

        return view('restaurant::hygiene.index', [
            'menu' => $this->menu->forUser($request->user()),
            'checks' => $checks,
            'day' => $day,
            'perDay' => max(0, (int) $this->settings->get('restaurant.hygiene.checks_per_day', 2)),
            'branches' => Branch::query()->get()->mapWithKeys(fn (Branch $b) => [$b->id => $b->name()])->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'area' => ['required', Rule::in(HygieneCheck::AREAS)],
            'spot' => ['nullable', 'string', 'max:120'],
            'branch_id' => ['nullable', 'integer', Rule::in(Branch::query()->pluck('id')->all())],
            'reading' => ['nullable', 'numeric', 'min:-60', 'max:300'],
            'passed' => ['nullable', 'boolean'],
            'action_taken' => ['nullable', 'string', 'max:300'],
        ]);

        if (HygieneCheck::measured($data['area'])) {
            if (! isset($data['reading']) || $data['reading'] === '') {
                throw ValidationException::withMessages(['reading' => __('restaurant::validation.reading_needed')]);
            }
            $passed = HygieneCheck::passes($data['area'], (string) $data['reading']);
        } else {
            $data['reading'] = null;
            $passed = $request->boolean('passed');
        }

        if (! $passed && trim((string) ($data['action_taken'] ?? '')) === '') {
            throw ValidationException::withMessages(['action_taken' => __('restaurant::validation.action_needed')]);
        }

        HygieneCheck::query()->create([...$data, 'passed' => $passed, 'checked_at' => now(), 'checked_by' => Actor::userId()]);

        return redirect()->route('restaurant.hygiene.index')
            ->with('saved', $passed ? __('restaurant::message.check_passed') : __('restaurant::message.check_failed'));
    }

    private function day(Request $request): CarbonImmutable
    {
        $raw = (string) $request->query('day', '');

        try {
            return $raw !== '' ? CarbonImmutable::createFromFormat('Y-m-d', $raw)->startOfDay() : CarbonImmutable::today();
        } catch (\Throwable) {
            return CarbonImmutable::today();
        }
    }
}
