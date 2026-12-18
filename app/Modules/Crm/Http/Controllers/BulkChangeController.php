<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Contracts\PipelineBulk;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ CRM চতুর্থ ফাঁক ২৪ — লিড আর সুযোগ একসাথে বদলানো (crm.bulk.change; লেখে বিক্রয় নিজে, [[PipelineBulk]])।
 *
 * ⓘ বাছাই: টিক দেওয়া সারি, অথবা "ছাঁকনির সব" (বড়জোর PipelineBulk::MOST) — তখন সার্ভার একই ছাঁকনিতে আবার খোঁজে, পর্দার
 *   তালিকায় ভরসা না করে। ফল: কয়টা বদলাল, আর যেগুলো পারা গেল না সেগুলো কারণসহ।
 */
class BulkChangeController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly PipelineBulk $bulk,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:crm.bulk.change')];
    }

    public function index(Request $request): View
    {
        $tab = $request->query('tab') === 'deals' ? 'deals' : 'leads';
        $filter = $this->filter($request, $tab);
        $found = $tab === 'deals' ? $this->bulk->findDeals($request->user(), $filter) : $this->bulk->findLeads($request->user(), $filter);
        $page = LengthAwarePaginator::resolveCurrentPage();
        $rows = new LengthAwarePaginator(array_slice($found, ($page - 1) * 50, 50), count($found), 50, $page,
            ['path' => $request->url(), 'query' => $request->query()]);

        return view('crm::bulk.index', [
            'menu' => $this->menu->forUser($request->user()),
            'tab' => $tab,
            'filter' => $filter,
            'rows' => $rows,
            'matching' => count($found),
            'choices' => $this->bulk->choices(),
            'people' => $this->people(),
        ]);
    }

    public function apply(Request $request): RedirectResponse
    {
        $tab = $request->input('tab') === 'deals' ? 'deals' : 'leads';
        $choices = $this->bulk->choices();
        $data = $request->validate([
            'ids' => ['nullable', 'array', 'max:'.PipelineBulk::MOST],
            'ids.*' => ['integer'],
            'all' => ['nullable', 'boolean'],
            'owner_user_id' => ['nullable', 'integer', Rule::in(array_keys($this->people()))],
            'status' => ['nullable', 'string', Rule::in(array_keys($choices['statuses']))],
            'lost_reason' => ['nullable', 'string', 'max:255'],
            'source' => ['nullable', 'string', Rule::in(array_keys($choices['sources']))],
        ]);
        $ids = $request->boolean('all')
            ? array_column($tab === 'deals' ? $this->bulk->findDeals($request->user(), $this->filter($request, $tab)) : $this->bulk->findLeads($request->user(), $this->filter($request, $tab)), 'id')
            : array_map('intval', $data['ids'] ?? []);
        $back = redirect()->route('crm.bulk.index', ['tab' => $tab, ...array_filter($this->filter($request, $tab), fn ($v) => $v !== null)]);
        if ($ids === []) {
            return $back->withErrors(['ids' => __('crm::bulk.pick_some')]);
        }

        if ($tab === 'deals') {
            if (blank($data['owner_user_id'] ?? null)) {
                return $back->withErrors(['owner_user_id' => __('crm::bulk.pick_owner')]);
            }
            $result = $this->bulk->changeDeals($request->user(), $ids, ['salesperson_user_id' => (int) $data['owner_user_id']]);
        } else {
            $change = array_filter(['owner_user_id' => $data['owner_user_id'] ?? null, 'status' => $data['status'] ?? null,
                'lost_reason' => $data['lost_reason'] ?? null, 'source' => $data['source'] ?? null], fn ($v) => $v !== null && $v !== '');
            if (array_diff(array_keys($change), ['lost_reason']) === []) {
                return $back->withErrors(['status' => __('crm::bulk.pick_change')]);
            }
            $result = $this->bulk->changeLeads($request->user(), $ids, $change);
        }

        return $back->with('saved', __('crm::bulk.done', ['done' => $result['done'], 'skipped' => count($result['skipped'])]))
            ->with('skipped', array_slice($result['skipped'], 0, 30, true));
    }

    /** @return array{owner_id: ?int, status: ?string, source: ?string, stage_id: ?int, q: ?string} */
    private function filter(Request $request, string $tab): array
    {
        $in = fn (string $k) => filled($request->input('f_'.$k)) ? $request->input('f_'.$k) : null;

        return [
            'owner_id' => $in('owner_id') !== null ? (int) $in('owner_id') : null,
            'status' => $tab === 'leads' && is_string($in('status')) ? $in('status') : null,
            'source' => $tab === 'leads' && is_string($in('source')) ? $in('source') : null,
            'stage_id' => $tab === 'deals' && $in('stage_id') !== null ? (int) $in('stage_id') : null,
            'q' => is_string($in('q')) ? mb_substr(trim($in('q')), 0, 80) : null,
        ];
    }

    /** @return array<int, string> */
    private function people(): array
    {
        return User::query()->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))->where('is_active', true)
            ->orderBy('name')->pluck('name', 'id')->mapWithKeys(fn ($n, $id) => [(int) $id => (string) $n])->all();
    }
}
