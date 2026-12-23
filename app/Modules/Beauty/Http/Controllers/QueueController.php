<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers;

use App\Core\Engines\Queue\QueueEngine;
use App\Core\ListFilter\Panel;
use App\Core\Services\MenuBuilder;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\OneBranchPage;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Core\Support\ViewedBranch;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\QueueTicket;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Queue\QueueErrors;
use App\Modules\Beauty\Support\Lists\QueueListFilters;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ রিসেপশনের ওয়াক-ইন লাইন (বিউটি B0, নমুনা ট্যাব ২) — টোকেন দিন, ডাকুন, চেয়ারে বসান, শেষ, চলে গেছেন।
 * ⓘ অবস্থার সব বদল লাইন ইঞ্জিনে ([[QueueEngine]]); এখানে কেবল ফর্ম পড়া আর পর্দা।
 */
final class QueueController extends Controller
{
    public function __construct(private readonly QueueEngine $desk, private readonly MenuBuilder $menu) {}

    public function index(Request $request): View
    {
        $branch = $this->branch();
        $this->desk->noteDroppedBills($branch); // ⓘ ফেলা বিল → টোকেনের ইতিহাসে এক লাইন (মাল ফেরে না; CO, সিদ্ধান্ত ক)
        $today = QueueTicket::query()->where('branch_id', $branch)->whereDate('day', today());
        $pros = Professional::query()->where('active', true)->orderBy('display_name')->pluck('display_name', 'id');
        // ⭐ পুরো মান-বার (মালিকের আদেশ, 19 ডিসেম্বর 2026) — আগে তিন খোপের <ul>; এখন আজকের এক তালিকা: অপেক্ষায় (লাইনের ক্রমে), সেবায়, শেষ/চলে গেছেন।
        //   ⓘ ছাঁকনি আর খোঁজা সারিতে ([[QueueListFilters]]); কাজগুলো সারির ⋮-এ
        $all = self::models($this->desk->waiting($branch))
            ->concat((clone $today)->where('state', QueueTicket::SERVING)->orderBy('serving_at')->get())
            ->concat((clone $today)->whereIn('state', [QueueTicket::DONE, QueueTicket::LEFT])->orderByDesc('number')->get());
        $kept = QueueListFilters::keep($all, $request);
        $per = PerPage::of();
        $page = LengthAwarePaginator::resolveCurrentPage();
        $rows = new LengthAwarePaginator($kept->forPage($page, $per)->values(), $kept->count(), $per, $page, ['path' => $request->url(), 'query' => $request->query()]);

        return view('beauty::foh.queue.index', [
            'services' => self::serviceNames(Service::query()->where('active', true)->orderBy('name_en')->get(['id', 'name_en', 'name_bn'])),
            'pros' => $pros,
            'turns' => $this->desk->turns($branch),
            'menu' => $this->menu->forUser($request->user()),
            'rows' => $rows,
            'filters' => Panel::plain(QueueListFilters::set(), $request),
            'q' => trim(PhoneInput::text($request, 'q', '')),
            'stats' => $this->desk->stats($branch),
            'fromAway' => (clone $today)->whereIn('state', QueueTicket::OPEN)->whereIn('source', ['web', 'sms', 'qr'])->count(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:80'],
            'phone' => ['nullable', 'string', 'max:20'],
            'customer_id' => ['nullable', 'integer', Rule::exists('customers', 'id')->where('company_id', CompanyContext::id())],
            'services' => ['nullable', 'string', 'max:200'],
            'service_ids' => ['nullable', 'array', 'max:6'],
            'service_ids.*' => ['integer', Rule::exists('bw_services', 'id')->where('company_id', CompanyContext::id())],
            'professional_id' => ['nullable', 'integer', Rule::exists('bw_professionals', 'id')->where('company_id', CompanyContext::id())],
            'priority' => ['nullable', Rule::in(QueueTicket::PRIORITIES)],
        ]);
        $data['services'] = array_values(array_filter(array_map('trim', explode('+', (string) ($data['services'] ?? '')))));
        // ⓘ তালিকা থেকে সেবা বাছলে নামগুলোও টোকেনে — পর্দা আর টিভি আগের মতোই নাম দেখায়
        if ($data['services'] === [] && ($data['service_ids'] ?? []) !== []) {
            $data['services'] = array_values(self::serviceNames(Service::query()->whereKey($data['service_ids'])->get(['id', 'name_en', 'name_bn']))->all());
        }

        $id = QueueErrors::wrap(fn () => $this->desk->issue($this->branch(), [...$data, 'created_by' => $request->user()?->id]));

        return back()->with('status', __('beauty::foh.queue.issued', ['token' => QueueTicket::query()->findOrFail($id)->token()]));
    }

    public function call(Request $request, QueueTicket $ticket): RedirectResponse
    {
        QueueErrors::wrap(fn () => $this->desk->call((int) $ticket->id, str(PhoneInput::posted($request, 'station'))->toString()));

        return back()->with('status', __('beauty::foh.queue.called', ['token' => $ticket->token()]));
    }

    public function serve(Request $request, QueueTicket $ticket): RedirectResponse
    {
        // ⓘ ভুলটা সেই টোকেনের সারিতেই দেখায় (seat_<id>), পাতার সব কর্মী-ঘরে নয়
        $key = 'seat_'.$ticket->id;
        try {
            $pro = $request->validate([
                'professional_id' => ['nullable', 'integer', Rule::exists('bw_professionals', 'id')->where('company_id', CompanyContext::id())],
            ])['professional_id'] ?? null;
            QueueErrors::wrap(fn () => $this->desk->serve((int) $ticket->id, str(PhoneInput::posted($request, 'station'))->toString(), $pro === null ? null : (int) $pro));
        } catch (ValidationException $e) {
            throw ValidationException::withMessages([$key => collect($e->errors())->flatten()->first()]);
        }

        return back();
    }

    public function finish(QueueTicket $ticket): RedirectResponse
    {
        QueueErrors::wrap(fn () => $this->desk->finish((int) $ticket->id));

        return back();
    }

    public function leave(Request $request, QueueTicket $ticket): RedirectResponse
    {
        QueueErrors::wrap(fn () => $this->desk->leave((int) $ticket->id, str(PhoneInput::posted($request, 'reason'))->toString()));

        return back();
    }

    /** টিভি-পর্দা আর দরজার QR-এর ঠিকানা — চাবি না থাকলে প্রথমবার তৈরি (কেবল লাইন চালানোর চাবিধারী) */
    public function screen(Request $request, string $what = 'tv'): RedirectResponse
    {
        $settings = app(SettingsService::class);
        $token = (string) $settings->get('beauty.queue_token', '');
        if ($token === '') {
            $token = Str::random(40);
            $settings->set('beauty.queue_token', $token);
        }
        $code = strtolower((string) Company::query()->find(CompanyContext::id())?->code);
        $params = ['company' => $code, 'branch' => $this->branch(), 'token' => $token];

        return redirect()->route($what === 'join' ? 'beauty.queue.join' : 'beauty.queue.tv', $params);
    }

    /**
     * ইঞ্জিনের সারি (ক্রমে) → পর্দার মডেল, একই ক্রমে।
     *
     * @param  list<array<string, mixed>>  $rows
     * @return Collection<int, QueueTicket>
     */
    public static function models(array $rows): Collection
    {
        $ids = array_map(fn (array $r) => (int) $r['id'], $rows);
        $found = QueueTicket::query()->withoutGlobalScope('user-branch')->whereIn('id', $ids)->get()->keyBy('id');

        return collect($ids)->map(fn (int $id) => $found->get($id))->filter()->values();
    }

    /**
     * @param  Collection<int, Service>  $services
     * @return Collection<int, string> id => নাম (ভাষা দেখে)
     */
    private static function serviceNames(Collection $services): Collection
    {
        $bn = app()->getLocale() === 'bn';

        return $services->mapWithKeys(fn (Service $s) => [(int) $s->id => (string) ($bn && filled($s->name_bn) ? $s->name_bn : $s->name_en)]);
    }

    private function branch(): int
    {
        $branch = ViewedBranch::one() ?? CompanyContext::branchId();
        // ⓘ "সব শাখা"-তে কারণসহ পাতা, শুধু ৪০৪ নয় ([[\App\Core\Support\OneBranchPage]]; ডেমো হাঁটা, ২৩ ডিসেম্বর ২০২৬)
        if ($branch === null) {
            OneBranchPage::branch();
        }

        return (int) $branch;
    }
}
