<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Http\Controllers;

use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Engines\NumberSeries\NumberSeriesEngine;
use App\Core\Services\MenuBuilder;
use App\Core\Services\PartyRegistry;
use App\Http\Controllers\Controller;
use App\Models\Approval;
use App\Modules\Accounts\Models\DamagePass;
use App\Modules\Accounts\Services\AccountsSignature;
use App\Modules\Accounts\Services\DamagePassService;
use App\Modules\Accounts\Support\TradeCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ ড্যামেজ পাসের তালিকা (DMP) — মালিক, ২৫ ডিসেম্বর ২০২৬ ([[DamagePassService]])।
 *
 * ⓘ মাথা: কোন মাসের ড্যামেজ, কোম্পানির পাস নম্বর ও তারিখ, বর্ণনা। নিচে সারি: পার্টি, টাকা, (ইচ্ছা হলে) পণ্য আর পরিমাণ, মন্তব্য।
 * ⓘ চাবি নোটের: দেখা `accounts.note.view`, লেখা-পোস্ট-বাতিল `accounts.note.manage` — প্রতিটা সারি তো একটা ক্রেডিট নোটই।
 */
final class DamagePassController extends Controller implements HasMiddleware
{
    /** ⓘ ফর্মে শুরুর ফাঁকা সারি; "আরও সারি" চাপলে বাড়ে */
    public const ROWS = 15;

    /** ⓘ প্রতি সারিতে ৫টা ঘর; PHP এক ফর্মে ১০০০টার বেশি ঘর চুপচাপ ফেলে দেয় (`max_input_vars`) — লম্বা তালিকা Excel-এ */
    public const MAX_ROWS = 150;

    public function __construct(
        private readonly DamagePassService $passes,
        private readonly PartyRegistry $parties,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:accounts.note.view', only: ['show']),
            new Middleware('can:accounts.note.manage', only: ['create', 'store', 'post', 'cancel']),
        ];
    }

    public function create(Request $request): View|RedirectResponse
    {
        if (! $this->passes->isOn()) {
            return redirect()->route('accounts.damage_pass.index')->withErrors(['claim_month' => __('accounts::damage_pass.switched_off')]);
        }

        $old = old('lines');
        $rows = min(self::MAX_ROWS, max(self::ROWS, $request->integer('rows'), is_array($old) ? count($old) : 0));

        return view('accounts::damage-pass.create', [
            'menu' => $this->menu->forUser($request->user()),
            'parties' => collect($this->parties->forPicker())->firstWhere('type', 'customer')['options'] ?? [],
            'products' => collect(app(TradeCatalog::class)->products())
                ->mapWithKeys(fn (array $p) => [(string) $p['id'] => (string) $p['name']])->all(),
            'rows' => $rows,
            'canAddRows' => $rows < self::MAX_ROWS,
            'numberPreview' => app(NumberSeriesEngine::class)->upcoming(DamagePass::DOC_TYPE),
            'approver' => app(ApprovalEngine::class)->firstSigner(AccountsSignature::MODULE, AccountsSignature::DAMAGE_PASS, null, class_basename(DamagePass::class)),
            'month' => Carbon::today()->subMonthNoOverflow()->format('Y-m'),
            // ⭐ কোম্পানির Excel — আনার পাতায় এই ধরন আগে থেকে বাছা ([[DamagePassImporter]])
            'importUrl' => $request->user()?->can('system_admin.import.manage') === true ? route('system_admin.import.index', ['kind' => 'damage_pass']) : null,
            'listUrl' => route('accounts.damage_pass.index'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        // ⓘ "আরও সারি" — যা লেখা হয়েছে সব নিয়ে একই ফর্ম, আরও ফাঁকা সারিসহ; কিছু জমা হয় না
        if ($request->input('submit') === 'more') {
            $typed = $request->input('lines');
            $rows = (is_array($typed) ? count($typed) : 0) + self::ROWS;

            return redirect()->route('accounts.damage_pass.create', ['rows' => min(self::MAX_ROWS, $rows)])->withInput();
        }

        $data = $request->validate([
            'claim_month' => ['required', 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'pass_ref' => ['nullable', 'string', 'max:64'],
            'pass_date' => ['nullable', 'date', 'before_or_equal:today'],
            'narration' => ['nullable', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:1', 'max:'.self::MAX_ROWS],
            'lines.*' => ['array'],
            'lines.*.customer_id' => ['nullable', 'integer'],
            'lines.*.amount' => ['nullable', 'string', 'max:24'],
            'lines.*.product_id' => ['nullable', 'integer'],
            'lines.*.qty' => ['nullable', 'string', 'max:24'],
            'lines.*.remark' => ['nullable', 'string', 'max:255'],
            'submit' => ['nullable', 'string'],
        ]);

        $data['trx_date'] = Carbon::today()->toDateString();
        $data['lines'] = array_values($data['lines']);

        $pass = $this->passes->create($data);

        if ($request->input('submit') === 'send') {
            try {
                $pass = $this->passes->post($pass);
            } catch (ValidationException $stopped) {
                return redirect()->route('accounts.damage_pass.show', ['pass' => $pass->id])->withErrors($stopped->errors());
            }

            return redirect()->route('accounts.damage_pass.show', ['pass' => $pass->id])->with('saved', $this->postedWords($pass));
        }

        return redirect()->route('accounts.damage_pass.show', ['pass' => $pass->id])->with('saved', __('accounts::damage_pass.saved'));
    }

    public function show(Request $request, DamagePass $pass): View
    {
        $pass->load('lines');
        $pairs = $pass->lines->map(fn ($l) => ['customer', (int) $l->customer_id])->all();
        $catalog = app(TradeCatalog::class);
        $productNames = [];

        foreach ($pass->lines->pluck('product_id')->filter()->unique() as $id) {
            $productNames[(int) $id] = (string) ($catalog->product((int) $id)['name'] ?? '—');
        }

        return view('accounts::damage-pass.show', [
            'menu' => $this->menu->forUser($request->user()),
            'pass' => $pass,
            'names' => $this->parties->labelsOf($pairs),
            'routes' => $this->parties->routesOf($pairs),
            'places' => $this->parties->placesOf($pairs),
            'productNames' => $productNames,
            'waiting' => $pass->isDraft() && app(ApprovalEngine::class)->latestFor($pass, AccountsSignature::DAMAGE_PASS)?->status === Approval::PENDING,
            'listUrl' => route('accounts.damage_pass.index'),
        ]);
    }

    public function post(DamagePass $pass): RedirectResponse
    {
        $pass = $this->passes->post($pass);

        return back()->with('saved', $this->postedWords($pass));
    }

    public function cancel(Request $request, DamagePass $pass): RedirectResponse
    {
        $data = $request->validate(['cancel_reason' => ['required', 'string', 'max:500']]);

        $this->passes->cancel($pass, $data['cancel_reason']);

        return back()->with('saved', __('accounts::damage_pass.cancelled'));
    }

    private function postedWords(DamagePass $pass): string
    {
        return $pass->isDraft()
            ? __('accounts::note.awaiting_signature')
            : __('accounts::damage_pass.posted', ['count' => number_format((int) $pass->line_count)]);
    }
}
