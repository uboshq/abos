<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers;

use App\Core\Contracts\CustomerByPhone;
use App\Core\Engines\Waitlist\WaitlistEngine;
use App\Core\Engines\Waitlist\WaitlistRefused;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\WaitlistEntry;
use App\Modules\Beauty\Models\WaitlistOffer;
use App\Modules\Beauty\Support\BranchWall;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ বিউটি B2 — ডেস্কের অপেক্ষার তালিকা (abos-64): যোগ, "অপেক্ষায়" তালিকা, এক ক্লিকে বুকিং, বাদ — সব [[WaitlistEngine]] দিয়ে।
 *
 * ⓘ সময় ডেস্কে শাখার টাইমজোনে লেখা-পড়া; জমা UTC-তে (বুকিংয়ের মতো)।
 * ⓘ "বুক করুন" খবর-পাওয়া ঘরের শুরুতে, খবর না গেলে চাওয়া পরিসরের শুরুতে; ডেস্ক চাইলে সময় বদলে দেন।
 */
final class WaitlistController extends Controller
{
    public function __construct(private readonly MenuBuilder $menu, private readonly WaitlistEngine $engine) {}

    public function index(Request $request): View
    {
        $branch = (int) CompanyContext::branchId();
        $all = $request->query('show') === 'all';
        $rows = WaitlistEntry::query()->where('branch_id', $branch)
            ->when(! $all, fn ($q) => $q->whereIn('state', [WaitlistEngine::WAITING, WaitlistEngine::NOTIFIED]))
            ->orderBy('created_at')->orderBy('id')->paginate(50)->withQueryString();
        $offers = WaitlistOffer::query()->whereIn('waitlist_id', $rows->pluck('id'))->orderByDesc('id')->get()->unique('waitlist_id')->keyBy('waitlist_id');

        return view('beauty::foh.waitlist.index', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => $rows,
            'all' => $all,
            'tz' => $this->tz($branch),
            'offers' => $offers,
            'customers' => \App\Modules\Customer\Models\Customer::query()->whereIn('id', $rows->pluck('customer_id')->filter())->get()->keyBy('id'),
            'services' => Service::query()->where('active', true)->orderBy('name_en')->get(['id', 'code', 'name_en', 'name_bn']),
            'professionals' => Professional::query()->where('active', true)->orderBy('display_name')->get(['id', 'display_name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $cid = CompanyContext::id();
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:30'],
            'name' => ['nullable', 'string', 'max:160'],
            'service_id' => ['required', 'integer', Rule::exists('bw_services', 'id')->where('company_id', $cid)],
            'professional_id' => ['nullable', 'integer', Rule::exists('bw_professionals', 'id')->where('company_id', $cid)],
            'date' => ['required', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date'],
            'from' => ['required', 'date_format:H:i'],
            'to' => ['required', 'date_format:H:i'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);
        $branch = (int) CompanyContext::branchId();
        $tz = $this->tz($branch);
        $customer = app()->bound(CustomerByPhone::class)
            ? app(CustomerByPhone::class)->forPhone((int) $cid, (string) $data['phone'], $data['name'] ?? null, $branch) : null;

        $this->refusals(fn () => $this->engine->add($branch, $customer, (int) $data['service_id'],
            isset($data['professional_id']) ? (int) $data['professional_id'] : null,
            CarbonImmutable::parse($data['date'].' '.$data['from'], $tz), CarbonImmutable::parse(($data['date_to'] ?? $data['date']).' '.$data['to'], $tz),
            $request->user()?->id, $data['note'] ?? null));

        return redirect()->route('beauty.waitlist.index')->with('status', __('beauty::foh.waitlist.added'));
    }

    public function book(Request $request, WaitlistEntry $entry): RedirectResponse
    {
        BranchWall::guard($request->user(), $entry->branch_id); // ⛔ অন্য শাখার অপেক্ষার সারি — 404 (CO, 19 ডিসেম্বর)
        $data = $request->validate([
            'starts_at' => ['required', 'date'],
            'professional_id' => ['nullable', 'integer', Rule::exists('bw_professionals', 'id')->where('company_id', CompanyContext::id())],
        ]);
        $tz = $this->tz((int) $entry->branch_id);
        $id = $this->refusals(fn () => $this->engine->book((int) $entry->id, (int) CompanyContext::id(), CarbonImmutable::parse($data['starts_at'], $tz),
            isset($data['professional_id']) ? (int) $data['professional_id'] : null, $request->user()?->id));
        $day = CarbonImmutable::parse($data['starts_at'], $tz)->toDateString();

        return redirect()->route('beauty.waitlist.index')->with('status', __('beauty::foh.waitlist.booked', ['day' => CarbonImmutable::parse($day)->format('d/m/Y')]))
            ->with('beauty_booked', $id);
    }

    public function cancel(Request $request, WaitlistEntry $entry): RedirectResponse
    {
        BranchWall::guard($request->user(), $entry->branch_id);
        $this->refusals(fn () => $this->engine->cancel((int) $entry->id));

        return redirect()->route('beauty.waitlist.index')->with('status', __('beauty::foh.waitlist.removed'));
    }

    /** ইঞ্জিনের "না" → ফর্মের ভুল, নিজের ভাষায় */
    private function refusals(\Closure $do): mixed
    {
        try {
            return $do();
        } catch (WaitlistRefused $e) {
            throw ValidationException::withMessages([$e->field => __('beauty::foh.waitlist.refuse.'.$e->reason)]);
        }
    }

    private function tz(int $branchId): string
    {
        return (string) (\App\Modules\Beauty\Models\BranchProfile::query()->where('branch_id', $branchId)->value('timezone') ?: 'Asia/Dhaka');
    }
}
