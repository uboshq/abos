<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers;

use App\Core\Engines\Quote\QuoteEngine;
use App\Core\Engines\Quote\QuoteRefused;
use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Quote;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Support\BranchClock;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * ⭐ বিউটি — ব্রাইডাল কোটেশন আর কিস্তির সূচি (পরিকল্পনা §13 সারি 52; [[QuoteEngine]]): বুকিং থেকে দামের কাগজ, মেয়াদসহ;
 * গ্রাহক রাজি হলে কিস্তি ধরে পে-লিংক SMS-এ (D3-এর লিংক — টাকা বুকিংয়ের জমায়)। কাগজ ছাপা যায় ([[paper()]])।
 */
final class QuoteController extends Controller
{
    public function __construct(private readonly MenuBuilder $menu, private readonly QuoteEngine $engine) {}

    public function create(Request $request, Appointment $appointment): View
    {
        $today = BranchClock::today((int) $appointment->branch_id);
        $eventOn = CarbonImmutable::parse(BranchClock::dateOf((int) $appointment->branch_id, CarbonImmutable::parse((string) $appointment->getRawOriginal('starts_at'), 'UTC')));
        try {
            $owed = $this->engine->owed((int) $appointment->id);
        } catch (QuoteRefused) {
            $owed = '0.00';
        }
        $parts = max(1, min(QuoteEngine::MAX_INSTALLMENTS, $request->integer('parts', 3)));
        $until = $today->addDays(14)->lessThan($eventOn) ? $today->addDays(14) : $eventOn;

        return view('beauty::foh.quote.create', [
            'menu' => $this->menu->forUser($request->user()),
            'appointment' => $appointment,
            ...$this->facts($appointment),
            'owed' => $owed,
            'parts' => $parts,
            'suggested' => bccomp($owed, '0', 2) > 0 && $eventOn->greaterThanOrEqualTo($today) ? QuoteEngine::suggest($owed, $parts, $today, $eventOn) : [],
            'validUntil' => $until->toDateString(),
            'max' => QuoteEngine::MAX_INSTALLMENTS,
        ]);
    }

    public function store(Request $request, Appointment $appointment): RedirectResponse
    {
        $data = $request->validate([
            'valid_until' => ['required', 'date_format:Y-m-d'],
            'terms' => ['nullable', 'string', 'max:2000'],
            'installments' => ['required', 'array', 'max:'.QuoteEngine::MAX_INSTALLMENTS],
            'installments.*.due_on' => ['nullable', 'date_format:Y-m-d'],
            'installments.*.amount' => ['nullable', 'numeric', 'gt:0'],
        ]);
        try {
            $id = $this->engine->draft((int) $appointment->id, $data['valid_until'], array_values($data['installments']), $data['terms'] ?? null,
                BranchClock::today((int) $appointment->branch_id), $request->user()?->id);
        } catch (QuoteRefused $e) {
            return back()->withInput()->withErrors([$e->field => $this->why($e)]);
        }

        return redirect()->route('beauty.quote.show', Quote::query()->findOrFail($id)->public_id)->with('status', __('beauty::quote.made'));
    }

    public function show(Request $request, Quote $quote): View
    {
        $appointment = Appointment::query()->findOrFail($quote->appointment_id);

        return view('beauty::foh.quote.show', [
            'menu' => $this->menu->forUser($request->user()),
            'accounts' => app(\App\Modules\Accounts\Services\VoucherService::class)->moneyAccounts()->mapWithKeys(fn ($a) => [$a->id => $a->code.' · '.$a->name()])->all(),
            ...$this->paperData($quote, $appointment),
        ]);
    }

    /** ছাপার কাগজ — মেনু নেই; ⛔ গ্রাহকের ফোন কাগজে নয় */
    public function paper(Quote $quote): View
    {
        return view('beauty::foh.quote.paper', $this->paperData($quote, Appointment::query()->findOrFail($quote->appointment_id)));
    }

    public function accept(Request $request, Quote $quote): RedirectResponse
    {
        $this->own($quote);
        try {
            $this->engine->accept((int) $quote->id, BranchClock::today((int) $quote->branch_id), $request->user()?->id);
        } catch (QuoteRefused $e) {
            return back()->withErrors([$e->field => $this->why($e)]);
        }

        return back()->with('status', __('beauty::quote.accepted'));
    }

    public function send(Request $request, Quote $quote, int $seq): RedirectResponse
    {
        $this->own($quote);
        try {
            $url = $this->engine->sendInstallment((int) $quote->id, $seq, $request->user()?->id);
        } catch (QuoteRefused $e) {
            return back()->withErrors([$e->field => $this->why($e)]);
        }

        return back()->with('status', __('beauty::quote.sent', ['seq' => $seq]))->with('beauty_pay_link', $url);
    }

    /** ⓘ বুকিংটা এই ব্যবহারকারীর শাখার না হলে 404 — বুকিংয়ের নিজের শাখা-ছাঁকনি দিয়ে */
    private function own(Quote $quote): void
    {
        Appointment::query()->findOrFail($quote->appointment_id);
    }

    /** কিস্তির টাকা ডেস্কে (লিংক ছাড়া) — টাকার খাত বেছে */
    public function desk(Request $request, Quote $quote, int $seq): RedirectResponse
    {
        $this->own($quote);
        $data = $request->validate(['money_account_id' => ['required', 'integer']]);
        try {
            $this->engine->takeAtDesk((int) $quote->id, $seq, (int) $data['money_account_id'], $request->user()?->id);
        } catch (QuoteRefused $e) {
            return back()->withErrors([$e->field => $this->why($e)]);
        }

        return back()->with('status', __('beauty::quote.desk_taken', ['seq' => $seq]));
    }

    private function why(QuoteRefused $e): string
    {
        if (str_starts_with($e->reason, 'link_refused:')) {
            return substr($e->reason, strlen('link_refused:'));
        }

        return __('beauty::quote.refuse.'.$e->reason, ['max' => QuoteEngine::MAX_INSTALLMENTS]);
    }

    /** @return array<string, mixed> */
    private function paperData(Quote $quote, Appointment $appointment): array
    {
        $today = BranchClock::today((int) $quote->branch_id)->toDateString();
        $rows = $quote->installments()->with('payLink')->get()->map(fn ($r): array => [
            'seq' => (int) $r->seq,
            'due_on' => $r->due_on,
            'amount' => (string) $r->amount,
            'status' => $r->isPaid() ? 'paid' : ($r->payLink !== null && $r->payLink->isOpen() ? 'sent' : ($r->due_on->toDateString() < $today ? 'overdue' : 'due')),
        ]);

        return [
            'quote' => $quote,
            'appointment' => $appointment,
            ...$this->facts($appointment),
            'rows' => $rows,
            'paid' => $rows->where('status', 'paid')->reduce(fn (string $s, array $r) => bcadd($s, $r['amount'], 4), '0'),
            'expired' => $quote->state === QuoteEngine::OPEN && $quote->valid_until->toDateString() < $today,
            'branchName' => (string) Branch::query()->find($quote->branch_id)?->name(),
        ];
    }

    /** @return array{lines: \Illuminate\Support\Collection<int, array<string, mixed>>, customer: ?Customer, tz: string} */
    private function facts(Appointment $appointment): array
    {
        $tz = BranchClock::zone((int) $appointment->branch_id);
        $lines = AppointmentLine::query()->where('appointment_id', $appointment->id)->orderBy('starts_at')->get();
        $services = Service::query()->whereIn('id', $lines->pluck('service_id'))->get()->keyBy('id');
        $pros = Professional::query()->whereIn('id', $lines->pluck('professional_id')->filter())->pluck('display_name', 'id');
        $bn = app()->getLocale() === 'bn';

        return [
            'lines' => $lines->map(fn (AppointmentLine $l): array => [
                'guest' => (string) ($l->guest_name ?? ''),
                'service' => (string) ($bn && filled($services->get($l->service_id)?->name_bn) ? $services->get($l->service_id)->name_bn : ($services->get($l->service_id)?->name_en ?? '')),
                'at' => CarbonImmutable::parse((string) $l->getRawOriginal('starts_at'), 'UTC')->setTimezone($tz),
                'pro' => $l->professional_id ? (string) ($pros[$l->professional_id] ?? '') : null,
                'price' => (string) $l->price,
            ]),
            'customer' => $appointment->customer_id ? Customer::query()->find($appointment->customer_id) : null,
            'tz' => $tz,
        ];
    }
}
