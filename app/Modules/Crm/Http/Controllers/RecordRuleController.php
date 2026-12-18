<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Modules\Crm\Models\RecordRule;
use App\Modules\Crm\Services\RecordRuleBook;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

/** ⭐ CRM তৃতীয় ফাঁক ১৯ — রেকর্ডের নিয়ম বসানো, চালু-বন্ধ, মোছা (crm.rules.manage; [[RecordRuleBook]]) */
class RecordRuleController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly RecordRuleBook $book,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:crm.rules.manage')];
    }

    public function index(Request $request): View
    {
        $base = RecordRule::query()->where('company_id', CompanyContext::id())->inViewedBranch();

        return view('crm::rules.index', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => (clone $base)->with('branch')->orderBy('object')->orderBy('field')->orderBy('id')->paginate(PerPage::of())->withQueryString(),
            'totals' => ['all' => (clone $base)->count(), 'on' => (clone $base)->where('is_active', true)->count()],
            'branches' => Branch::query()->where('company_id', CompanyContext::id())->ordered()->get()->mapWithKeys(fn (Branch $b) => [$b->id => $b->name()])->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'object' => ['required', 'string', 'in:'.implode(',', array_keys(RecordRuleBook::FIELDS))],
            'field' => ['required', 'string', 'max:40'],
            'rule' => ['required', 'string', 'in:'.implode(',', array_keys(RecordRuleBook::RULES))],
            'value' => ['nullable', 'string', 'max:200'],
            'when_field' => ['nullable', 'string', 'max:40'],
            'when_value' => ['nullable', 'string', 'max:100'],
            'message' => ['required', 'string', 'max:200'],
            'branch_id' => ['nullable', 'integer'],
        ]);
        abort_if(filled($data['branch_id'] ?? null) && ! Branch::query()->where('company_id', CompanyContext::id())->whereKey($data['branch_id'])->exists(), 404);
        try {
            $this->book->save($request->user(), $data);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['rule' => $e->getMessage()]);
        }

        return back()->with('saved', __('crm::rules.saved'));
    }

    public function toggle(Request $request, int $rule): RedirectResponse
    {
        DB::transaction(function () use ($rule): void {
            $row = RecordRule::query()->where('company_id', CompanyContext::id())->lockForUpdate()->findOrFail($rule);
            $row->forceFill(['is_active' => ! $row->is_active])->save();
        });

        return back()->with('saved', __('crm::rules.saved'));
    }

    public function destroy(Request $request, int $rule): RedirectResponse
    {
        RecordRule::query()->where('company_id', CompanyContext::id())->findOrFail($rule)->delete();

        return back()->with('saved', __('crm::rules.removed'));
    }
}
