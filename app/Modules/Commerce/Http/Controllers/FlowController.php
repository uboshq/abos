<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Core\ListFilter\FindBox;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Commerce\Models\Flow;
use App\Modules\Commerce\Models\FlowRun;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Services\Flows;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ D6 Flow (29 Dec 2026) — নিয়মের তালিকা, বানানো/বদলানো, চালু/বন্ধ; শেষ চলাগুলো ([[Flows]])।
 */
final class FlowController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:commerce.view'),
            new Middleware('can:commerce.flow.manage', except: ['index']),
        ];
    }

    public function index(Request $request): View
    {
        return view('commerce::flow.index', [
            'menu' => $this->menu->forUser($request->user()),
            // ⓘ সব দোকানের নিয়ম (storefront_id null) সব শাখায় দেখা যায়
            'flows' => Flow::query()->with('storefront')->where(fn ($q) => $q->whereNull('storefront_id')->orWhereIn('storefront_id', Storefront::viewedIds()))->tap(fn ($q) => FindBox::offer($q, ['name', 'storefront']))->orderBy('name')->get(),
            'runs' => FlowRun::query()->with(['flow', 'order.salesOrder'])->whereIn('online_order_id', OnlineOrder::viewedIds())
                ->tap(Standard::on(dates: 'created_at', picks: ['status' => [__('core.list_filter.status'), 'status', 'commerce::flow.status.']], of: ['flow_id']))->latest('id')->limit(50)->get(),
        ]);
    }

    public function create(Request $request): View
    {
        return $this->form($request, null);
    }

    public function edit(Request $request, Flow $flow): View
    {
        $this->mustSee($flow);

        return $this->form($request, $flow);
    }

    public function save(Request $request, ?Flow $flow = null): RedirectResponse
    {
        $this->mustSee($flow);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'storefront_id' => ['nullable', 'integer', Rule::in(Storefront::query()->inViewedBranch()->pluck('id')->all())],
            'trigger' => ['required', Rule::in(Flow::TRIGGERS)],
            'conditions' => ['nullable', 'array', 'max:'.Flow::MAX_CONDITIONS],
            'conditions.*.field' => ['nullable', Rule::in(array_keys(Flow::FIELDS))],
            'conditions.*.op' => ['nullable', Rule::in(['gte', 'lte', 'in', 'eq'])],
            'conditions.*.value' => ['nullable', 'string', 'max:500'],
            'actions' => ['required', 'array', 'max:'.Flow::MAX_ACTIONS],
            'actions.*.type' => ['nullable', Rule::in(Flow::ACTIONS)],
            'actions.*.to' => ['nullable', 'string', 'max:500'],
            'actions.*.text' => ['nullable', 'string', 'max:'.Flows::MAX_TEXT],
        ]);

        $conditions = [];

        foreach ($data['conditions'] ?? [] as $i => $c) {
            if (blank($c['field'] ?? null)) {
                continue;
            }

            $ops = Flow::FIELDS[$c['field']];
            $op = in_array($c['op'] ?? null, $ops, true) ? $c['op'] : $ops[0];
            $value = trim((string) ($c['value'] ?? ''));

            // ⓘ সংখ্যা কেবল দশমিক ছাঁচে (1e5, 0x1A, " 5" নয়) — নইলে চলার সময় হিসাব ভাঙত
            if ($value === '' || (in_array($c['field'], ['total', 'risk_score'], true) && preg_match(Flows::NUMBER, $value) !== 1)
                || ($c['field'] === 'first_order' && ! in_array($value, ['0', '1'], true))) {
                throw ValidationException::withMessages(["conditions.{$i}.value" => __('commerce::flow.refuse.value')]);
            }

            $conditions[] = ['field' => $c['field'], 'op' => $op, 'value' => $value];
        }

        $actions = [];

        foreach ($data['actions'] as $i => $a) {
            if (blank($a['type'] ?? null)) {
                continue;
            }

            $to = trim((string) ($a['to'] ?? ''));
            $text = trim((string) ($a['text'] ?? ''));

            if ($text === '') {
                throw ValidationException::withMessages(["actions.{$i}.text" => __('commerce::flow.refuse.text')]);
            }

            foreach (array_filter(array_map('trim', explode(',', $to))) as $one) {
                $bad = match ($a['type']) {
                    'sms_staff' => preg_match('/^(?:\+?88)?01[3-9]\d{8}$/', $one) !== 1,
                    'email_staff' => filter_var($one, FILTER_VALIDATE_EMAIL) === false,
                    default => false,
                };

                if ($bad) {
                    throw ValidationException::withMessages(["actions.{$i}.to" => __('commerce::flow.refuse.to', ['v' => $one])]);
                }

                // ⛔ কর্মীর খবর কেবল এই কোম্পানির কর্মীর নম্বর/মেইলে — বাইরের কারও কাছে অর্ডারের তথ্য নয়
                if (in_array($a['type'], ['sms_staff', 'email_staff'], true) && ! $this->isStaff($a['type'], $one)) {
                    throw ValidationException::withMessages(["actions.{$i}.to" => __('commerce::flow.refuse.not_staff', ['v' => $one])]);
                }
            }

            if (in_array($a['type'], ['sms_staff', 'email_staff'], true) && $to === '') {
                throw ValidationException::withMessages(["actions.{$i}.to" => __('commerce::flow.refuse.to_needed')]);
            }

            $actions[] = ['type' => $a['type'], 'to' => $to, 'text' => $a['type'] === 'tag' ? mb_substr($text, 0, 30) : $text];
        }

        if ($actions === []) {
            throw ValidationException::withMessages(['actions' => __('commerce::flow.refuse.no_action')]);
        }

        $values = ['name' => $data['name'], 'storefront_id' => $data['storefront_id'] ?? null, 'trigger' => $data['trigger'],
            'conditions' => $conditions, 'actions' => $actions, 'is_active' => $request->boolean('is_active')];

        $flow === null
            ? Flow::query()->create($values + ['company_id' => CompanyContext::id(), 'created_by' => $request->user()?->id])
            : $flow->update($values);

        return redirect()->route('commerce.flow.index')->with('saved', __('commerce::flow.saved'));
    }

    /** ⓘ অন্য শাখার দোকানের flow — দেখা বা বদলানো নয় (হেডারের শাখা) */
    private function mustSee(?Flow $flow): void
    {
        abort_if($flow !== null && $flow->storefront_id !== null
            && ! Storefront::query()->inViewedBranch()->whereKey($flow->storefront_id)->exists(), 404);
    }

    private function isStaff(string $type, string $to): bool
    {
        $staff = User::query()->whereHas('companies', fn ($q) => $q->where('companies.id', CompanyContext::id()));

        if ($type === 'email_staff') {
            return $staff->whereRaw('LOWER(email) = ?', [mb_strtolower($to)])->exists();
        }

        $tail = substr((string) preg_replace('/\D/', '', $to), -11);

        return $staff->whereNotNull('mobile')->pluck('mobile')
            ->contains(fn ($m) => substr((string) preg_replace('/\D/', '', (string) $m), -11) === $tail);
    }

    private function form(Request $request, ?Flow $flow): View
    {
        return view('commerce::flow.form', [
            'menu' => $this->menu->forUser($request->user()),
            'flow' => $flow,
            'shops' => Storefront::query()->inViewedBranch()->orderBy('code')->get()->mapWithKeys(fn ($s) => [$s->id => $s->code.' · '.$s->name_en])->all(),
        ]);
    }
}
