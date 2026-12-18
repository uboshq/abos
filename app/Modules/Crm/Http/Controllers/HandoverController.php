<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Contracts\SalesHandover;
use App\Core\Services\MenuBuilder;
use App\Core\Services\NotificationService;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Crm\Models\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * ⭐ CRM তৃতীয় ফাঁক ১৬ — একজনের খোলা লিড আর সুযোগ একসাথে আরেকজনের হাতে (crm.handover.manage)।
 *
 * ⓘ লেখে বিক্রয় ([[SalesHandover]]); CRM নিজের দিকে সেই লিড-সুযোগের খোলা কাজগুলো (আগের মানুষের) নতুন মানুষকে দেয়,
 *   আর নতুন মানুষকে একটা খবর পাঠায়। ⓘ "কার থেকে" তালিকায় নিষ্ক্রিয় মানুষও — চলে যাওয়া কর্মীর কাজ সরানোই মূল কাজ।
 */
class HandoverController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly SalesHandover $handover,
        private readonly NotificationService $notifications,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:crm.handover.manage')];
    }

    public function index(Request $request): View
    {
        $from = (int) $request->query('from', 0);
        $people = $this->people();
        $from = isset($people[$from]) ? $from : null;

        return view('crm::handover.index', [
            'menu' => $this->menu->forUser($request->user()),
            'people' => $people,
            'receivers' => $this->handover->receivers(),
            'from' => $from,
            'open' => $from === null ? null : $this->handover->openOf($request->user(), $from),
            'activities' => $from === null ? 0 : Activity::query()->where('owner_user_id', $from)->where('status', 'open')->count(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $people = $this->people();
        $data = $request->validate([
            'from_user_id' => ['required', 'integer'],
            'to_user_id' => ['required', 'integer', 'different:from_user_id'],
            'leads' => ['nullable', 'boolean'],
            'deals' => ['nullable', 'boolean'],
        ]);
        abort_unless(isset($people[(int) $data['from_user_id']]), 404);
        if (! $request->boolean('leads') && ! $request->boolean('deals')) {
            throw ValidationException::withMessages(['leads' => __('crm::handover.pick_one')]);
        }

        try {
            $moved = DB::transaction(function () use ($request, $data): array {
                $moved = $this->handover->handOver($request->user(), (int) $data['from_user_id'], (int) $data['to_user_id'],
                    $request->boolean('leads'), $request->boolean('deals'));
                /* ⓘ সরানো লিড-সুযোগের খোলা কাজ — আগের মানুষের হাতে যা ছিল কেবল সেগুলো */
                /* ⓘ লিড-সুযোগ আগেই দেখা-যাচাই — কাজ খোঁজা শাখার দেয়াল ছাড়া, কোম্পানি ধরে (Service Mgt-এর রিভিউ) */
                $moved['activities'] = Activity::query()->withoutGlobalScope('user-branch')->where('company_id', CompanyContext::id())->where('owner_user_id', (int) $data['from_user_id'])->where('status', 'open')
                    ->where(fn ($q) => $q->whereIn('lead_id', $moved['leads'] ?: [0])->orWhereIn('opportunity_id', $moved['deals'] ?: [0]))
                    ->lockForUpdate()->get()
                    ->each(fn (Activity $a) => $a->forceFill(['owner_user_id' => (int) $data['to_user_id']])->save())
                    ->count();

                return $moved;
            });
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['to_user_id' => $e->getMessage()]);
        }

        $counts = ['leads' => count($moved['leads']), 'deals' => count($moved['deals']), 'activities' => $moved['activities'], 'skipped' => $moved['skipped'] ?? 0];
        $to = User::query()->whereKey((int) $data['to_user_id'])->first();
        if ($to !== null && ($counts['leads'] > 0 || $counts['deals'] > 0)) {
            $this->notifications->send($to, 'crm.handover', __('crm::handover.notice_title', ['name' => $people[(int) $data['from_user_id']]]),
                __('crm::handover.done', $counts), route('crm.activity.index'));
        }

        return redirect()->route('crm.handover.index')->with('saved', __('crm::handover.done', $counts)
            .($counts['skipped'] > 0 ? ' '.__('crm::handover.skipped', ['n' => $counts['skipped']]) : ''));
    }

    /** @return array<int, string> এই কোম্পানির সবাই, নিষ্ক্রিয়রাও */
    private function people(): array
    {
        return User::query()->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))->orderBy('name')
            ->get(['id', 'name', 'is_active'])
            ->mapWithKeys(fn (User $u) => [(int) $u->id => $u->name.($u->is_active ? '' : ' ('.__('crm::handover.inactive').')')])->all();
    }
}
