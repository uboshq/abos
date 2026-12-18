<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Service\Models\Technician;
use App\Modules\Service\Models\Tool;
use App\Modules\Service\Models\ToolLoan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ সার্ভিসের ফাঁক ১৪৮ — যন্ত্রপাতির খাতা: তালিকা (কার কাছে, কত দিন), নতুন যন্ত্র, দেওয়া, ফেরত।
 *   ⓘ অনুমতি service.technician.manage; একটা যন্ত্র এক সময়ে একজনের কাছেই।
 */
final class ToolController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:service.technician.manage')];
    }

    public function index(Request $request): View
    {
        return view('service::tool.index', [
            'menu' => $this->menu->forUser($request->user()),
            'tools' => $this->filtered($request->boolean('late'), $request->boolean('calibration'))->paginate(50)->withQueryString(),
            'loanDays' => $this->loanDays(),
            'late' => $request->boolean('late'),
            'calibration' => $request->boolean('calibration'), // ⭐ ফাঁক ৩২১
            'technicians' => Technician::query()->with('user')->where('is_active', true)->get()->mapWithKeys(fn (Technician $t) => [$t->id => $t->name()])->all(),
        ]);
    }

    /** ⭐ ফাঁক ৩২৪ — একটা যন্ত্রের পাতা: কার কাছে কবে গেল আর ফিরল (নষ্ট কিনা), আর ক্যালিব্রেশনের খাতা (ফাঁক ৩২৩) */
    public function show(Request $request, Tool $tool): View
    {
        return view('service::tool.show', [
            'menu' => $this->menu->forUser($request->user()),
            'tool' => $tool,
            'loans' => $tool->loans()->with('technician.user')->latest('out_at')->latest('id')->paginate(30, ['*'], 'loans')->withQueryString(),
            'calibrations' => $tool->calibrations()->with('user')->paginate(30, ['*'], 'cals')->withQueryString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9\-]+$/', Rule::unique('svc_tools', 'code')->where('company_id', \App\Core\Support\CompanyContext::id())],
            'name' => ['required', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:200'],
            'calibration_months' => ['nullable', 'integer', 'min:1', 'max:60'], // ⭐ ফাঁক ২৬৬
        ]);
        $months = isset($data['calibration_months']) ? (int) $data['calibration_months'] : null;
        Tool::query()->create([...$data, 'code' => mb_strtoupper($data['code']), 'is_active' => true, 'created_by' => $request->user()?->id,
            'calibration_months' => $months, 'calibration_due' => $months === null ? null : today()->addMonthsNoOverflow($months)]);

        return redirect()->route('service.tool.index')->with('saved', __('service::message.tool_saved'));
    }

    public function lend(Request $request, Tool $tool): RedirectResponse
    {
        $data = $request->validate(['technician_id' => ['required', 'integer', Rule::in(Technician::query()->where('is_active', true)->pluck('id')->all())]]);
        DB::transaction(function () use ($tool, $data, $request): void {
            $locked = Tool::query()->lockForUpdate()->findOrFail($tool->id);
            if (! $locked->is_active || ToolLoan::query()->where('tool_id', $locked->id)->whereNull('back_at')->exists()) {
                throw ValidationException::withMessages(['technician_id' => __('service::validation.tool_not_free')]);
            }
            ToolLoan::query()->create(['tool_id' => $locked->id, 'technician_id' => (int) $data['technician_id'], 'out_at' => now(), 'out_by' => $request->user()?->id]);
        });

        return redirect()->route('service.tool.index')->with('saved', __('service::message.tool_lent'));
    }

    public function back(Request $request, Tool $tool): RedirectResponse
    {
        $data = $request->validate(['back_note' => ['nullable', 'string', 'max:200'], 'damaged' => ['nullable', 'boolean']]);
        if ($request->boolean('damaged') && trim((string) ($data['back_note'] ?? '')) === '') {
            throw ValidationException::withMessages(['back_note' => __('service::validation.tool_damage_note')]);
        }
        // ⓘ রিভিউ ১৯ ডিসেম্বর — খোলা ধার তালার ভেতরে খোঁজা (দুবার "ফেরত" একসাথে এলে একটাই লেখা)
        DB::transaction(function () use ($tool, $data, $request): void {
            $loan = ToolLoan::query()->where('tool_id', $tool->id)->whereNull('back_at')->lockForUpdate()->first();
            if ($loan === null) {
                throw ValidationException::withMessages(['back_note' => __('service::validation.tool_not_out')]);
            }
            $loan->forceFill(['back_at' => now(), 'back_by' => $request->user()?->id, 'back_note' => $data['back_note'] ?? null, 'damaged' => $request->boolean('damaged')])->save();
        });

        return redirect()->route('service.tool.index')->with('saved', __('service::message.tool_back'));
    }

    /** ⭐ ফাঁক ২৬৬ — ক্যালিব্রেশন হলো: আজ লেখা, পরেরটা মাসের ব্যবধান ধরে */
    public function calibrated(Request $request, Tool $tool): RedirectResponse
    {
        abort_unless($tool->calibration_months !== null, 422);
        // ⭐ ফাঁক ৩২৩ — ল্যাব, সনদ নম্বর আর টীকা খাতায়; যন্ত্রে আগের মতো শেষ দিন আর পরেরটা
        $data = $request->validate(['lab' => ['nullable', 'string', 'max:120'], 'cert_no' => ['nullable', 'string', 'max:60'], 'cal_note' => ['nullable', 'string', 'max:200']]);
        DB::transaction(function () use ($tool, $data, $request): void {
            $next = today()->addMonthsNoOverflow((int) $tool->calibration_months);
            $tool->forceFill(['calibrated_on' => today(), 'calibration_due' => $next])->save();
            \App\Modules\Service\Models\ToolCalibration::query()->create(['tool_id' => $tool->id, 'calibrated_on' => today(), 'lab' => $data['lab'] ?? null,
                'cert_no' => $data['cert_no'] ?? null, 'next_due' => $next, 'note' => $data['cal_note'] ?? null, 'user_id' => $request->user()?->id]);
        });

        return redirect()->route('service.tool.index')->with('saved', __('service::message.tool_calibrated'));
    }

    /** ⭐ ফাঁক ৩২৫ — যন্ত্র বাদ (ভাঙা, হারানো, বিক্রি): কারণ লাগবেই; কারো হাতে থাকলে আগে ফেরত নিতে হবে */
    public function retire(Request $request, Tool $tool): RedirectResponse
    {
        $data = $request->validate(['retired_reason' => ['required', 'string', 'max:200']]);
        DB::transaction(function () use ($tool, $data): void {
            $locked = Tool::query()->lockForUpdate()->findOrFail($tool->id);
            if (! $locked->is_active) {
                throw ValidationException::withMessages(['retired_reason' => __('service::validation.tool_already_retired')]);
            }
            if (ToolLoan::query()->where('tool_id', $locked->id)->whereNull('back_at')->exists()) {
                throw ValidationException::withMessages(['retired_reason' => __('service::validation.tool_out_cannot_retire')]);
            }
            $locked->forceFill(['is_active' => false, 'retired_on' => today(), 'retired_reason' => $data['retired_reason']])->save();
        });

        return redirect()->route('service.tool.index')->with('saved', __('service::message.tool_retired'));
    }

    /** ⭐ ফাঁক ২৬৭ — কত দিন বাইরে থাকলে "দেরি" (সেটিং `service.tool.loan_days`) */
    private function loanDays(): int
    {
        return max(1, (int) app(\App\Core\Services\SettingsService::class)->get('service.tool.loan_days', 7));
    }

    /** ⓘ তালিকা আর CSV-র একই ছাঁকনি আর ক্রম */
    private function filtered(bool $late, bool $calibration = false): \Illuminate\Database\Eloquent\Builder
    {
        return Tool::query()->with(['openLoan.technician.user'])
            // ⭐ ফাঁক ২৮৮ — কতবার ধার গেল আর কতবার ভাঙা ফিরল
            ->withCount(['loans', 'loans as damaged_count' => fn ($l) => $l->where('damaged', true)])
            // ⭐ ফাঁক ২৬৭ — "?late=1": কেবল বেশি দিন বাইরে থাকা
            ->when($late, fn ($q) => $q->whereHas('loans', fn ($l) => $l->whereNull('back_at')->where('out_at', '<', now()->subDays($this->loanDays()))))
            // ⭐ ফাঁক ৩২১ — "?calibration=1": ক্যালিব্রেশন পেরিয়ে গেছে বা ৩০ দিনের মধ্যে (Tool::calibrationState-এর একই সীমা)
            ->when($calibration, fn ($q) => $q->whereNotNull('calibration_due')->whereDate('calibration_due', '<=', today()->addDays(30)))
            ->orderByDesc('is_active')->orderBy('code');
    }

    /**
     * ⭐ ফাঁক ২৮১ — যন্ত্রপাতির খাতা CSV-তে (বছরশেষের গোনা, বিমা): কোড, নাম, চালু কি না, এখন কার হাতে আর কবে থেকে, ক্যালিব্রেশনের দিন;
     *   তালিকার একই "দেরি" ছাঁকনি। Excel-এর বাংলার জন্য BOM, সূত্র-ঢোকানো আটকাতে ' আগে।
     */
    public function export(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $query = $this->filtered($request->boolean('late'), $request->boolean('calibration'));
        app(\App\Core\Services\ExportJournal::class)->wrote((clone $query)->count());
        $safe = fn (?string $v): string => preg_match('/^[=+\-@\t\r]/', ltrim((string) $v, ' ')) === 1 ? "'".$v : (string) $v;

        return response()->streamDownload(function () use ($query, $safe): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_map(fn (string $k): string => (string) __('service::field.tool_csv.'.$k), ['code', 'name', 'active', 'holder', 'out_at', 'calibrated_on', 'calibration_due', 'note', 'loans', 'damaged']));
            foreach ($query->lazy(500) as $t) {
                fputcsv($out, array_map($safe, [$t->code, $t->name, $t->is_active ? '1' : '0', $t->openLoan?->technician?->name(),
                    $t->openLoan?->out_at?->format('Y-m-d'), $t->calibrated_on?->format('Y-m-d'), $t->calibration_due?->format('Y-m-d'), $t->note, $t->loans_count, $t->damaged_count]));
            }
            fclose($out);
        }, 'tools-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * ⭐ ফাঁক ৩৩৩ — ক্যালিব্রেশনের খাতা CSV-তে (ISO অডিট, ব্র্যান্ডের সার্ভিস-সেন্টার পরিদর্শন): সময়ের মধ্যে প্রতিটা ক্যালিব্রেশন —
     *   দিন, যন্ত্রের কোড আর নাম, ল্যাব, সনদ নম্বর, পরেরটা কবে, টীকা, কে লিখলেন। Excel-এর বাংলার জন্য BOM, সূত্র-ঢোকানো আটকাতে ' আগে।
     */
    public function calibrationsCsv(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        [$from, $to] = KpiController::span($request);
        $query = \App\Modules\Service\Models\ToolCalibration::query()->with(['tool', 'user'])
            ->whereBetween('calibrated_on', [$from->toDateString(), $to->toDateString()])->orderBy('calibrated_on')->orderBy('id');
        app(\App\Core\Services\ExportJournal::class)->wrote((clone $query)->count());
        $safe = fn (mixed $v): string => preg_match('/^[=+\-@\t\r]/', ltrim((string) $v, ' ')) === 1 ? "'".$v : (string) $v;

        return response()->streamDownload(function () use ($query, $safe): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_map(fn (string $k): string => (string) __('service::field.tool_cal_csv.'.$k), ['calibrated_on', 'code', 'name', 'lab', 'cert_no', 'next_due', 'note', 'by']));
            foreach ($query->lazy(500) as $c) {
                fputcsv($out, array_map($safe, [$c->calibrated_on->format('Y-m-d'), $c->tool?->code, $c->tool?->name, $c->lab, $c->cert_no,
                    $c->next_due?->format('Y-m-d'), $c->note, $c->user?->name]));
            }
            fclose($out);
        }, 'calibrations-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
