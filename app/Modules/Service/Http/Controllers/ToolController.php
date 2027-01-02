<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\ListFilter\ChoiceFacet;
use App\Core\ListFilter\Columns;
use App\Core\ListFilter\HeaderSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Service\Models\Technician;
use App\Modules\Service\Models\Tool;
use App\Modules\Service\Models\ToolLoan;
use Illuminate\Database\Eloquent\Builder;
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
        $term = trim(PhoneInput::text($request, 'q', ''));
        $filters = Columns::set([(new ChoiceFacet('state', (string) __('service::field.status'), [
            'free' => ['label' => (string) __('service::field.tool_free'), 'tone' => 'green', 'apply' => fn (Builder $q) => $q->where('is_active', true)->whereDoesntHave('openLoan')],
            'out' => ['label' => (string) __('service::field.tool_out'), 'tone' => 'amber', 'apply' => fn (Builder $q) => $q->whereHas('openLoan')],
            'off' => ['label' => (string) __('service::field.bulletin_is_off'), 'tone' => 'slate', 'apply' => fn (Builder $q) => $q->where('is_active', false)],
        ]))->look('teal', '●')]);
        $list = Tool::query()->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('code', 'like', '%'.$term.'%')->orWhere('name', 'like', '%'.$term.'%')));
        $whole = clone $list;
        $filters = $filters->plus(Standard::facets(clone $whole, dates: 'created_at', by: 'created_by'));
        $filters->apply($list, $request);

        return view('service::tool.index', [
            'filters' => Panel::of($filters, fn () => clone $whole, $request),
            'menu' => $this->menu->forUser($request->user()),
            'tools' => $list->with(['openLoan.technician.user'])->tap(fn ($q) => HeaderSort::offer($q, 'created_at', null))->orderByDesc('is_active')->orderBy('code')->paginate(\App\Core\Support\PerPage::of())->withQueryString(),
            'technicians' => Technician::query()->with('user')->where('is_active', true)->get()->mapWithKeys(fn (Technician $t) => [$t->id => $t->name()])->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9\-]+$/', Rule::unique('svc_tools', 'code')->where('company_id', \App\Core\Support\CompanyContext::id())],
            'name' => ['required', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);
        Tool::query()->create([...$data, 'code' => mb_strtoupper($data['code']), 'is_active' => true, 'created_by' => $request->user()?->id]);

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
}
