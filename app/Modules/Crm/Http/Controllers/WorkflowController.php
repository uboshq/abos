<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\ListFilter\Columns;
use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Crm\Models\Mark;
use App\Modules\Crm\Models\Workflow;
use App\Modules\Crm\Models\WorkflowRun;
use App\Modules\Crm\Models\WorkflowWait;
use App\Modules\Crm\Services\TicketDesk;
use App\Modules\Crm\Services\Workflows;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * ⭐ নিয়মের ছক (rule builder) — "যখন ঘটে → যদি মেলে → তাহলে করো", পর্দায় বানানো ([[Workflows]]; ১৮ ডিসেম্বর ২০২৬)।
 *
 * ⓘ ইঞ্জিন আগে থেকেই ছিল (ঘটনা, শর্ত, কাজ, একবারই চলা) — কেবল পর্দা ছিল না; এখানে নতুন ইঞ্জিন নেই।
 * ⓘ JavaScript ছাড়া: আগে ঘটনা বাছা (?trigger=), তারপর সেই ঘটনার ঘরগুলোই শর্তে আসে; শর্ত ৫টা, কাজ ৪টা সারি।
 * ⛔ crm.workflow.view দেখা আর চলার খাতা; crm.workflow.manage বানানো, বদল, চালু/বন্ধ।
 */
final class WorkflowController extends Controller implements HasMiddleware
{
    public const CONDITION_ROWS = 5;

    public const ACTION_ROWS = 4;

    public function __construct(
        private readonly Workflows $workflows,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:crm.workflow.view'),
            new Middleware('can:crm.workflow.manage', only: ['create', 'store', 'edit', 'update', 'toggle']),
        ];
    }

    public function index(Request $request): View
    {
        // ⭐ ABOS-এর তালিকার ছাঁচ (CO ২০ ডিসেম্বর ২০২৬) — খোঁজা (নাম), কখন আর চালু/বন্ধ প্যানেলে (গোনাসহ), সাজানো, পাতা
        $list = fn () => Workflow::query()->when(trim(PhoneInput::text($request, 'q')) !== '', fn ($q) => $q->where('name', 'like', '%'.addcslashes(trim(PhoneInput::text($request, 'q')), '%_\\').'%'));
        $filters = Columns::set([
            Columns::is('trigger', __('crm::workflow.when'), 'trigger',
                collect(array_keys(Workflows::TRIGGERS))->mapWithKeys(fn ($t) => [$t => (__('crm::workflow.triggers')[$t] ?? $t)])->all()),
            Columns::is('active', __('crm::workflow.state'), 'is_active', ['1' => __('crm::page.state.on'), '0' => __('crm::page.state.off')]),
        ]);
        $query = $list();
        $filters = $filters->plus(Standard::facets($list(), dates: 'created_at', by: 'created_by'));
        $filters->apply($query, $request);
        $rules = ListSort::apply($query, $request, ['code' => [['trigger', 'asc'], ['sort_order', 'asc'], ['id', 'asc']], 'name_az' => ['name', 'asc'], 'newest' => ['id', 'desc']])
            ->paginate(PerPage::of())->withQueryString();
        $counts = WorkflowRun::query()->selectRaw('workflow_id, status, COUNT(*) as n')
            ->whereIn('workflow_id', $rules->pluck('id'))->groupBy('workflow_id', 'status')->get()
            ->groupBy('workflow_id')->map(fn ($g) => $g->pluck('n', 'status')->map(fn ($n) => (int) $n)->all())->all();

        return view('crm::workflow.index', [
            'menu' => $this->menu->forUser($request->user()),
            'filters' => Panel::of($filters, $list, $request),
            'rules' => $rules,
            'counts' => $counts,
            /* ⭐ চতুর্থ ফাঁক ২৭ — কয়টা জিনিস এখন অপেক্ষায় */
            'waiting' => WorkflowWait::query()->selectRaw('workflow_id, COUNT(*) as n')
                ->whereIn('workflow_id', $rules->pluck('id'))->groupBy('workflow_id')->pluck('n', 'workflow_id')->map(fn ($n) => (int) $n)->all(),
            'runs' => WorkflowRun::query()->orderByDesc('id')->limit(50)->get(),
            'names' => Workflow::query()->pluck('name', 'id')->all(),
            'canManage' => $request->user()->can('crm.workflow.manage'),
        ]);
    }

    public function create(Request $request): View
    {
        $trigger = PhoneInput::text($request, 'trigger', '');

        return $this->form($request, new Workflow(['trigger' => isset(Workflows::TRIGGERS[$trigger]) ? $trigger : null, 'is_active' => true]));
    }

    public function edit(Request $request, int $workflow): View
    {
        return $this->form($request, Workflow::query()->findOrFail($workflow));
    }

    public function store(Request $request): RedirectResponse
    {
        $rule = $this->save($request, null);

        return redirect()->route('crm.workflow.index')->with('saved', __('crm::workflow.saved', ['name' => $rule->name]));
    }

    public function update(Request $request, int $workflow): RedirectResponse
    {
        $rule = $this->save($request, Workflow::query()->findOrFail($workflow));

        return redirect()->route('crm.workflow.index')->with('saved', __('crm::workflow.saved', ['name' => $rule->name]));
    }

    public function toggle(Request $request, int $workflow): RedirectResponse
    {
        $rule = Workflow::query()->findOrFail($workflow);

        /* ⛔ SMS-এর নিয়ম চালু করা — আলাদা চাবি */
        if (! $rule->is_active && collect((array) $rule->actions)->contains('type', 'send_sms') && ! $request->user()->can('crm.workflow.sms')) {
            throw ValidationException::withMessages(['actions' => __('crm::workflow.sms_key')]);
        }
        $rule->is_active = ! $rule->is_active;
        $rule->save();

        return back()->with('saved', __($rule->is_active ? 'crm::workflow.on_now' : 'crm::workflow.off_now'));
    }

    private function form(Request $request, Workflow $rule): View
    {
        $trigger = $rule->trigger;

        return view('crm::workflow.form', [
            'menu' => $this->menu->forUser($request->user()),
            'rule' => $rule,
            'triggers' => collect(array_keys(Workflows::TRIGGERS))->mapWithKeys(fn ($t) => [$t => (__('crm::workflow.triggers')[$t] ?? $t)])->all(),
            'fields' => $trigger !== null
                ? collect(Workflows::TRIGGERS[$trigger][1])->mapWithKeys(fn ($f) => [$f => __('crm::workflow.fields.'.$f)])->all() : [],
            'ops' => collect(Workflows::OPS)->mapWithKeys(fn ($o) => [$o => __('crm::workflow.ops.'.$o)])->all(),
            'actionTypes' => collect(Workflows::ACTIONS)
                ->reject(fn ($a) => ($a === 'set_priority' && $trigger !== 'ticket.created') || ($a === 'send_sms' && ! $request->user()->can('crm.workflow.sms')))
                ->mapWithKeys(fn ($a) => [$a => __('crm::workflow.actions.'.$a)])->all(),
            'users' => User::query()->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))
                ->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all(),
            'marks' => Mark::query()->where('is_active', true)->orderBy('name_en')->get()->mapWithKeys(fn (Mark $m) => [$m->id => $m->name()])->all(),
            'smsPurpose' => $trigger !== null ? Workflows::SMS_PURPOSE[$trigger] : null,
            'priorities' => collect(TicketDesk::PRIORITIES)->mapWithKeys(fn ($p) => [$p => $p])->all(),
            'conditions' => array_pad(array_values((array) ($rule->conditions ?? [])), self::CONDITION_ROWS, []),
            'actions' => array_pad(array_values((array) ($rule->actions ?? [])), self::ACTION_ROWS, []),
        ]);
    }

    private function save(Request $request, ?Workflow $rule): Workflow
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'trigger' => ['required', Rule::in(array_keys(Workflows::TRIGGERS))],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'wait_days' => ['nullable', 'integer', 'min:0', 'max:'.Workflows::MOST_WAIT_DAYS],
            'conditions' => ['nullable', 'array', 'max:'.self::CONDITION_ROWS],
            'conditions.*.field' => ['nullable', 'string', 'max:40'],
            'conditions.*.op' => ['nullable', 'string', 'max:20'],
            'conditions.*.value' => ['nullable', 'string', 'max:300'],
            'actions' => ['nullable', 'array', 'max:'.self::ACTION_ROWS],
            'actions.*.type' => ['nullable', 'string', 'max:20'],
            'actions.*.user_id' => ['nullable', 'integer'],
            'actions.*.subject' => ['nullable', 'string', 'max:200'],
            'actions.*.days' => ['nullable', 'integer'],
            'actions.*.mark_id' => ['nullable', 'integer'],
            'actions.*.priority' => ['nullable', 'string', 'max:10'],
            'actions.*.text' => ['nullable', 'string', 'max:480'],
        ]);

        /* ⓘ ফাঁকা সারি বাদ; "এর যেকোনো একটা"-র মান কমা দিয়ে আলাদা */
        $conditions = collect($data['conditions'] ?? [])->filter(fn ($c) => trim((string) ($c['field'] ?? '')) !== '' && trim((string) ($c['op'] ?? '')) !== '')
            ->map(fn ($c) => ['field' => (string) $c['field'], 'op' => (string) $c['op']]
                + (in_array($c['op'], ['empty', 'not_empty'], true) ? []
                    : ['value' => $c['op'] === 'in'
                        ? array_values(array_filter(array_map('trim', explode(',', (string) ($c['value'] ?? ''))), fn ($v) => $v !== ''))
                        : trim((string) ($c['value'] ?? ''))]))
            ->values()->all();
        $actions = collect($data['actions'] ?? [])->filter(fn ($a) => trim((string) ($a['type'] ?? '')) !== '')
            ->map(fn ($a) => match ((string) $a['type']) {
                'assign_user' => ['type' => 'assign_user', 'user_id' => (int) ($a['user_id'] ?? 0)],
                'create_todo' => ['type' => 'create_todo', 'subject' => trim((string) ($a['subject'] ?? '')), 'days' => (int) ($a['days'] ?? 0)],
                'add_mark' => ['type' => 'add_mark', 'mark_id' => (int) ($a['mark_id'] ?? 0)],
                'set_priority' => ['type' => 'set_priority', 'priority' => (string) ($a['priority'] ?? '')],
                'send_sms' => ['type' => 'send_sms', 'text' => trim((string) ($a['text'] ?? '')), 'purpose' => Workflows::SMS_PURPOSE[$data['trigger']]],
                default => ['type' => (string) $a['type']],
            })->values()->all();

        /* ⛔ নিয়মে SMS — আলাদা চাবি (crm.workflow.sms) */
        if (collect($actions)->contains('type', 'send_sms') && ! $request->user()->can('crm.workflow.sms')) {
            throw ValidationException::withMessages(['actions' => __('crm::workflow.sms_key')]);
        }

        /* ⛔ বাছা কর্মী এই কোম্পানির কেউ হতে হবে — অন্য কোম্পানির মানুষের হাতে লিড নয় */
        foreach ($actions as $a) {
            if ($a['type'] === 'assign_user' && ! User::query()->whereKey($a['user_id'])
                ->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))->exists()) {
                throw ValidationException::withMessages(['actions' => __('crm::workflow.user_wrong')]);
            }
        }

        try {
            $rule = $this->workflows->save((int) CompanyContext::id(), (string) $data['name'], (string) $data['trigger'],
                $conditions, $actions, (int) $request->user()->id, $rule, (int) ($data['wait_days'] ?? 0));
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['actions' => $e->getMessage()]);
        }

        if (array_key_exists('sort_order', $data) && $data['sort_order'] !== null) {
            $rule->sort_order = (int) $data['sort_order'];
            $rule->save();
        }

        return $rule;
    }
}
