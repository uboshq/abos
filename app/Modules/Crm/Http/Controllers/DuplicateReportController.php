<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Modules\Crm\Services\PossibleDuplicates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

/** ⭐ CRM চতুর্থ ফাঁক ২৯ — সম্ভাব্য দ্বিগুণ (crm.duplicates.view; "আলাদা" বলা crm.duplicates.manage; [[PossibleDuplicates]]) */
class DuplicateReportController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly PossibleDuplicates $duplicates,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:crm.duplicates.view'),
            new Middleware('can:crm.duplicates.manage', only: ['dismiss']),
        ];
    }

    public function index(Request $request): View
    {
        $kind = in_array($request->query('kind'), PossibleDuplicates::KINDS, true) ? PhoneInput::text($request, 'kind') : 'customers';
        $found = $this->duplicates->find($kind, $request->user());
        $page = LengthAwarePaginator::resolveCurrentPage();
        $groups = new LengthAwarePaginator(array_slice($found['groups'], ($page - 1) * 25, 25), count($found['groups']), 25, $page,
            ['path' => $request->url(), 'query' => $request->query()]);

        return view('crm::duplicates.index', [
            'menu' => $this->menu->forUser($request->user()),
            'kind' => $kind,
            'groups' => $groups,
            'totals' => ['groups' => count($found['groups']), 'records' => array_sum(array_map(fn ($g) => count($g['members']), $found['groups'])),
                'read' => $found['read']],
            'capped' => $found['capped'],
            'branches' => Branch::query()->whereIn('id', array_filter(array_unique(array_column($found['groups'], 'branch_id'))))->get(['id', 'name_en', 'name_bn'])
                ->mapWithKeys(fn (Branch $b) => [(int) $b->id => (string) ($b->name_bn ?: $b->name_en)])->all(),
            'canManage' => $request->user()->can('crm.duplicates.manage'),
        ]);
    }

    public function dismiss(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(PossibleDuplicates::KINDS)],
            'ids' => ['required', 'array', 'min:2', 'max:50'],
            'ids.*' => ['integer'],
        ]);
        try {
            $this->duplicates->dismiss($data['kind'], $data['ids'], $request->user());
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['ids' => $e->getMessage()]);
        }

        return back()->with('saved', __('crm::duplicates.dismissed'));
    }
}
