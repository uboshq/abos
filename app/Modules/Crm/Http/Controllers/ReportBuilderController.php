<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\Money;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Crm\Models\ReportSubscription;
use App\Modules\Crm\Services\ReportBuilder;
use App\Modules\Crm\Services\ReportSubscriptions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * ⭐ CRM দ্বিতীয় ফাঁক ৬ — নিজের রিপোর্ট (crm.report.build)। চাওয়াটা ঠিকানায় (GET), তাই একই পাতা CSV/প্রিন্ট হয়, আর রাখা রিপোর্ট
 * খোলা মানে ঐ ঠিকানায় যাওয়া। সারি চালানোর মানুষের দেখার দেয়ালের ভিতরে।
 */
class ReportBuilderController extends Controller implements HasMiddleware
{
    private const KEYS = ['object', 'columns', 'group', 'measure', 'from', 'to', 'where_field', 'where_value'];

    public function __construct(
        private readonly ReportBuilder $builder,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:crm.report.build')];
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $objects = $this->builder->objectsFor($user);
        $settings = null;
        $grouped = null;
        $rows = null;
        $totals = null;
        $columns = [];
        // ⓘ ফলের টেবিলের সর্বমোট (সব পাতার) — টাকার ঘরের যোগ টেবিলের নিজের শেষ সারিতে
        $grand = [];

        if ($request->filled('object')) {
            try {
                $settings = $this->builder->clean($request->only(self::KEYS), $user);
            } catch (InvalidArgumentException $e) {
                throw ValidationException::withMessages(['object' => $e->getMessage()]);
            }

            if ($settings['group'] !== null) {
                $grouped = $this->builder->grouped($settings, $user);
                /* ⓘ বারের মাপ bcmath-এ — যোগফল টাকা হতে পারে */
                $top = Money::of($settings['measure'] === 'sum' ? $grouped->max('total') : $grouped->max('count'));
                $max = bccomp($top, '1', 4) < 0 ? '1' : $top;
                $columns = [
                    ['key' => 'label', 'label' => $this->builder->fieldLabel($settings['object'], $settings['group']), 'render' => fn ($r) => $r->label],
                    ['key' => 'count', 'label' => __('crm::builder.count'), 'width' => '7rem', 'render' => fn ($r) => (string) $r->count, 'total' => 'quantity'],
                    ...($settings['sum'] !== null ? [['key' => 'total', 'label' => __('crm::builder.sum_of', ['field' => $this->builder->fieldLabel($settings['object'], $settings['sum'])]),
                        'width' => '10rem', 'render' => fn ($r) => Money::format($r->total), 'total' => 'money']] : []),
                    ['key' => 'bar', 'label' => __('crm::builder.bar'), 'render' => fn ($r) => new HtmlString('<span class="block h-2 rounded-(--radius-field) bg-(--color-link)" style="width:'
                        .max(1, (int) bcdiv(bcmul('100', Money::of($settings['measure'] === 'sum' ? $r->total : $r->count), 4), $max, 0)).'%"></span>')],
                ];
                // ⓘ সব ভাগ এক পাতায় — ভাগগুলোর যোগই গোটা ফলের
                $grand = ['count' => (string) $grouped->sum('count')]
                    + ($settings['sum'] !== null ? ['total' => $grouped->reduce(fn (string $c, $r): string => bcadd($c, (string) $r->total, 2), '0')] : []);
            } else {
                $rows = $this->builder->rows($settings, $user);
                $totals = $this->builder->totals($settings, $user);
                $names = $this->builder->namesFor($settings['object'], $rows->items());
                $object = $settings['object'];
                foreach ($settings['columns'] as $field) {
                    $columns[] = ['key' => $field, 'label' => $this->builder->fieldLabel($object, $field),
                        'render' => fn ($r) => $this->builder->display($object, $field, $r->{$field}, $names),
                        ...($field === $totals['field'] ? ['total' => 'money', 'raw' => fn ($r) => $r->{$field}] : [])];
                }
                if ($totals['field'] !== null && in_array($totals['field'], $settings['columns'], true)) {
                    $grand = [$totals['field'] => $totals['total']];
                }
            }
        }

        return view('crm::builder.index', [
            'menu' => $this->menu->forUser($user),
            'objects' => $objects,
            // ⓘ জিনিসের নাম — অন্য মডিউলের জিনিস নিজের লেখা দেয় ([[ReportBuilder::objectLabel()]])
            'objectLabels' => collect($objects)->mapWithKeys(fn ($o) => [$o => $this->builder->objectLabel($o)])->all(),
            'fields' => collect($objects)->mapWithKeys(fn ($o) => [$o => $this->builder->fieldsFor($o, $user)])->all(),
            'settings' => $settings,
            'grouped' => $grouped,
            'rows' => $rows,
            'totals' => $totals,
            'columns' => $columns,
            'grand' => $grand,
            'saved' => $this->builder->savedFor($user)->latest('id')->paginate(PerPage::of(), ['*'], 'saved_page'),
            /* ⭐ চতুর্থ ফাঁক ২৩ — কোন রিপোর্ট নিজে থেকে আমার কাছে আসে */
            'every' => ReportSubscription::query()->where('user_id', $user->id)
                ->get(['report_id', 'frequency', 'is_active', 'stopped_because'])->keyBy('report_id'),
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $request->validate(['name' => ['required', 'string', 'max:120'], 'shared' => ['nullable', 'boolean']]);

        try {
            $settings = $this->builder->clean($request->only(self::KEYS), $request->user());
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['object' => $e->getMessage()]);
        }

        $this->builder->save(PhoneInput::posted($request, 'name'), $settings, $request->user(), $request->boolean('shared'));

        return redirect()->route('crm.builder.index', array_filter($settings, fn ($v) => $v !== null && $v !== false))
            ->with('saved', __('crm::builder.saved'));
    }

    public function open(Request $request, int $report): RedirectResponse
    {
        $row = $this->builder->savedFor($request->user())->findOrFail($report);
        $s = (array) $row->settings;

        return redirect()->route('crm.builder.index', array_filter(array_intersect_key($s, array_flip(self::KEYS)), fn ($v) => $v !== null && $v !== false && $v !== ''));
    }

    public function forget(Request $request, int $report): RedirectResponse
    {
        $row = $this->builder->savedFor($request->user())->where('owner_user_id', $request->user()->id)->findOrFail($report);
        $row->delete();

        return redirect()->route('crm.builder.index')->with('saved', __('crm::builder.forgotten'));
    }

    /** ⭐ চতুর্থ ফাঁক ২৩ — রাখা রিপোর্ট নিজের কাছে নিয়মিত আনা, বা থামানো ([[ReportSubscriptions]]) */
    public function every(Request $request, int $report): RedirectResponse
    {
        $data = $request->validate(['frequency' => ['required', 'string', 'in:off,'.implode(',', ReportSubscription::FREQUENCIES)]]);
        try {
            app(ReportSubscriptions::class)->choose($request->user(), $report, $data['frequency']);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['frequency' => $e->getMessage()]);
        }

        return back()->with('saved', __($data['frequency'] === 'off' ? 'crm::builder.every_stopped' : 'crm::builder.every_saved'));
    }
}
