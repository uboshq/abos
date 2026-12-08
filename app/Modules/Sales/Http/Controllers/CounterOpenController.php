<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\Money;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Accounts\Models\CashCount;
use App\Modules\Accounts\Models\CashTill;
use App\Modules\Sales\Models\CounterShift;
use App\Modules\Sales\Services\CounterDesk;
use App\Modules\Sales\Services\ShiftService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ POS কাউন্টার খোলা — মালিকের ok করা নমুনার পর্দা ১ (৮ ডিসেম্বর ২০২৬; `মালিকের-ফাইল/POS-কাউন্টার-ABOS-নমুনা-৪-ডিসেম্বর`, নমুনা-২)।
 *
 * ⓘ চার ধাপ এক পর্দায়: ১ আপনি কে (লগইন থেকে) · ২ কোন কাউন্টার · ৩ নোট ধরে না-দেখে গোনা (blind count) · ৪ যিনি টাকা দিলেন তাঁর পিন।
 *   আসল নিয়ম সবই [[CounterDesk::open()]]-এ (দুজনের সই, পার্থক্যের সীমা, হাতবদল, গণনার কাগজ) — এখানে কেবল পর্দা আর ফর্ম।
 * ⓘ কাউন্টার মোডে আঁকা ([[CounterMode]]) — মেনু-বার ছাড়া, উপরে চিকন নেভি পট্টি।
 * ⛔ শিফট আগেই খোলা থাকলে এই পর্দা নয়, সোজা বিক্রির পর্দা — একজনের দুটো শিফট ডাটাবেজেই আটকায়।
 */
final class CounterOpenController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        // ⓘ কাউন্টারের একই চাবি ([[PosController]]) — খোলা মানেই বিক্রির প্রথম ধাপ
        return [new Middleware('can:sales.pos')];
    }

    public function __construct(
        private readonly CounterDesk $desk,
        private readonly ShiftService $shifts,
        private readonly SettingsService $settings,
        private readonly MenuBuilder $menu,
    ) {}

    public function show(Request $request): View|RedirectResponse
    {
        $me = $request->user();

        if ($this->shifts->openFor((int) $me->id) !== null) {
            return redirect()->route('sales.pos.index', ['counter' => 1]);
        }

        // ⓘ কাউন্টার মোডেই আঁকা — মেনু-বার ছাড়া, উপরে চিকন পট্টি ([[CounterMode]])
        if (! \App\Core\Support\CounterMode::wanted()) {
            return redirect()->route('sales.pos.open', ['counter' => 1, ...$request->only('till')]);
        }

        $tills = $this->tills();
        $chosen = $request->integer('till') ?: (int) ($tills->first(fn (object $t) => $t->state === 'free')->id ?? 0);

        return view('sales::counter.open', [
            'menu' => $this->menu->forUser($me),
            'me' => $me,
            'tills' => $tills,
            'chosen' => $chosen,
            'givers' => $this->givers($tills->firstWhere('id', $chosen)?->holder_id),
            'notes' => CashCount::DENOMINATIONS,
            'differenceLimit' => $this->money(CounterDesk::DIFFERENCE_LIMIT, '50'),
            'drawerLimit' => $this->money(CounterDesk::DRAWER_LIMIT, '50000'),
            'openAlone' => (bool) $me->can(CounterDesk::OPEN_ALONE),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'cash_till_id' => ['required', 'integer',
                Rule::exists((new CashTill)->getTable(), 'id')->where('company_id', CompanyContext::id())->where('is_active', true)],
            'notes' => ['required', 'array'],
            'notes.*' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'handed_by' => ['required', 'integer'],
            'handed_pin' => ['required', 'string', 'regex:/^[0-9]{4,8}$/'],
            'narration' => ['nullable', 'string', 'max:500'],
        ]);

        $till = CashTill::query()->findOrFail($data['cash_till_id']);

        $this->desk->open($till, $data['notes'], (int) $data['handed_by'], (string) $data['handed_pin'], $data['narration'] ?? null);

        return redirect()
            ->route('sales.pos.index', ['counter' => 1])
            ->with('saved', __('sales::counter.opened', ['till' => $till->name()]));
    }

    /**
     * শাখার সব কাউন্টার — চলছে (কে, কখন থেকে) · খালি (শেষ কে বন্ধ করেছেন) · বন্ধ (নিষ্ক্রিয়)।
     *
     * @return Collection<int, object{id: int, name: string, holder_id: int|null, state: string, note: string}>
     */
    private function tills(): Collection
    {
        $tills = CashTill::query()->orderByDesc('is_active')->orderBy('code')->get();
        $open = CounterShift::query()->open()->with('user')->whereIn('cash_till_id', $tills->pluck('id'))->get()->keyBy('cash_till_id');
        $last = CounterShift::query()->where('status', CounterShift::CLOSED)->with('user')
            ->whereIn('cash_till_id', $tills->pluck('id'))->orderByDesc('closed_at')->get()->unique('cash_till_id')->keyBy('cash_till_id');

        /** @var Collection<int, object{id: int, name: string, holder_id: int|null, state: string, note: string}> $rows */
        $rows = $tills->map(function (CashTill $till) use ($open, $last): object {
            $running = $open->get($till->id);
            $closed = $last->get($till->id);

            [$state, $note] = match (true) {
                ! $till->is_active => ['shut', __('sales::counter.till_shut')],
                $running !== null => ['busy', __('sales::counter.till_busy', ['name' => $running->user->name ?? '—', 'time' => $running->opened_at?->format('H:i') ?? ''])],
                $closed !== null => ['free', __('sales::counter.till_last_closed', ['name' => $closed->user->name ?? '—', 'time' => $closed->closed_at?->format('d-m-Y H:i') ?? ''])],
                default => ['free', __('sales::counter.till_never')],
            };

            return (object) ['id' => (int) $till->id, 'name' => $till->name(), 'holder_id' => $till->holder_id !== null ? (int) $till->holder_id : null,
                'state' => $state, 'note' => (string) $note];
        })->values();

        return $rows;
    }

    /**
     * কে টাকা দিতে পারেন — ড্রয়ারের এখনকার ধারক, আর যাঁর তত্ত্বাবধানের চাবি আছে ([[CounterDesk::open()]]-এর একই নিয়ম)।
     *
     * @return Collection<int, User>
     */
    private function givers(?int $holderId): Collection
    {
        $company = (int) CompanyContext::id();
        $me = (int) auth()->id();

        return User::query()
            ->whereHas('companies', fn ($q) => $q->whereKey($company))
            ->orderBy('name')
            ->get()
            ->filter(fn (User $u) => (int) $u->id !== $me && ((int) $u->id === $holderId || $u->canInCompany($company, CounterDesk::SUPERVISE)))
            ->values();
    }

    private function money(string $key, string $fallback): string
    {
        $value = trim((string) $this->settings->get($key, $fallback));

        return Money::format(is_numeric($value) ? $value : $fallback);
    }
}
