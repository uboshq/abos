<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Crm\Services\ActivityGoals;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * ⭐ CRM তৃতীয় ফাঁক ১৩ — কাজের লক্ষ্য আর লিডারবোর্ড ([[ActivityGoals]])।
 *   crm.goal.view    নিজের সারি আর নিজের স্থান (কতজনের মধ্যে কত)
 *   crm.goal.manage  সবার সারি, লক্ষ্য বসানো
 * ⛔ কেবল-দেখার মানুষ অন্যের নাম আর সংখ্যা দেখেন না — নিজের জায়গাটুকু।
 */
class GoalController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly ActivityGoals $goals,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:crm.goal.view'), new Middleware('can:crm.goal.manage', only: ['set'])];
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $month = $this->month($request);
        $all = $user->can('crm.goal.manage');
        $people = $this->people();
        $people[(int) $user->id] ??= (string) $user->name;
        $board = $this->goals->board((int) CompanyContext::id(), $month, $people);
        $mine = collect($board)->firstWhere('user_id', (int) $user->id);

        return view('crm::goal.index', [
            'menu' => $this->menu->forUser($user),
            'month' => $month,
            'rows' => $all ? $board : array_values(array_filter([$mine])),
            'totals' => collect(ActivityGoals::METRICS)->mapWithKeys(fn ($m) => [$m => array_sum(array_map(fn ($r) => $r['actual'][$m], $all ? $board : array_filter([$mine])))])->all(),
            'place' => ['rank' => $mine['rank'] ?? null, 'of' => count($board)],
            'canManage' => $all,
            'people' => $all ? ['' => __('crm::goal.everyone')] + $people : [],
            'editable' => $month->greaterThanOrEqualTo(CarbonImmutable::now()->startOfMonth()),
        ]);
    }

    public function set(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'month' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'user_id' => ['nullable', 'integer', Rule::in(array_keys($this->people()))],
            'metric' => ['required', Rule::in(ActivityGoals::METRICS)],
            'target' => ['required', 'integer', 'min:0', 'max:100000'],
        ]);
        $month = CarbonImmutable::createFromFormat('Y-m-d', $data['month'].'-01')->startOfDay();
        try {
            $this->goals->set($request->user(), (int) CompanyContext::id(), $month, isset($data['user_id']) ? (int) $data['user_id'] : null, $data['metric'], (int) $data['target']);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['target' => $e->getMessage()]);
        }

        return redirect()->route('crm.goal.index', ['month' => $data['month']])->with('saved', __('crm::goal.saved'));
    }

    /** @return array<int, string> কোম্পানির সচল মানুষ যাঁদের লক্ষ্য দেখার চাবি আছে */
    private function people(): array
    {
        return User::query()->where('is_active', true)
            ->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))
            ->get(['id', 'name'])->filter(fn (User $u) => $u->can('crm.goal.view'))
            ->sortBy('name')->mapWithKeys(fn (User $u) => [(int) $u->id => (string) $u->name])->all();
    }

    private function month(Request $request): CarbonImmutable
    {
        $raw = PhoneInput::text($request, 'month', '');

        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $raw) === 1
            ? CarbonImmutable::createFromFormat('Y-m-d', $raw.'-01')->startOfDay()
            : CarbonImmutable::now()->startOfMonth();
    }
}
