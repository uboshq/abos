<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers;

use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\ProfessionalBlock;
use App\Modules\Beauty\Models\SlotHold;
use App\Modules\Beauty\Support\Lists\BlockListFilters;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ কর্মীর ব্যক্তিগত ব্লক সময় (পরিকল্পনা §13 সারি ১৩) — রিসেপশন বা ম্যানেজার লেখেন; ইঞ্জিন সেই সময়ে কর্মীকে বসায় না।
 * ⛔ আগের বুকিং পড়ে এমন সময়ে ব্লক নয় — আগে বুকিং সরাতে হবে (নইলে গ্রাহক এসে দেখবেন কর্মী নেই)।
 */
final class ProfessionalBlockController extends Controller
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public function index(Request $request): View
    {
        $tz = $this->tz();
        $q = trim(PhoneInput::text($request, 'q', ''));
        $list = ProfessionalBlock::query()
            ->when($q !== '', fn ($w) => $w->where('reason', 'like', '%'.str_replace(['%', '_'], ['\\%', '\\_'], $q).'%'))
            ->tap(fn ($w) => ListSort::apply($w, $request, BlockListFilters::SORTS));
        // ⭐ পুরো মান-বার (মালিকের আদেশ, 19 ডিসেম্বর 2026) — আগে কেবল আসছে-গুলো, 200-তে থামা; এখন ছাঁকনি আর পাতা ([[BlockListFilters]])
        $filters = BlockListFilters::set($tz);
        $whole = clone $list;
        $filters = $filters->plus(Standard::facets(clone $whole, by: 'created_by'));
        $filters->apply($list, $request);
        $rows = $list->paginate(PerPage::of())->withQueryString();
        $names = Professional::query()->whereIn('id', $rows->pluck('professional_id'))->pluck('display_name', 'id');
        $rows->setCollection($rows->getCollection()->map(fn (ProfessionalBlock $b) => (object) [
            'model' => $b,
            'pro' => (string) ($names[$b->professional_id] ?? ''),
            'from' => CarbonImmutable::parse((string) $b->getRawOriginal('starts_at'), 'UTC')->setTimezone($tz),
            'to' => CarbonImmutable::parse((string) $b->getRawOriginal('ends_at'), 'UTC')->setTimezone($tz),
        ]));

        return view('beauty::booking.blocks', [
            'menu' => $this->menu->forUser($request->user()),
            'pros' => Professional::query()->where('active', true)->orderBy('display_name')->pluck('display_name', 'id')->all(),
            'rows' => $rows,
            'q' => $q,
            'filters' => Panel::of($filters, fn () => clone $whole, $request),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'professional_id' => ['required', 'integer', Rule::exists('bw_professionals', 'id')->where('company_id', CompanyContext::id())],
            'date' => ['required', 'date_format:Y-m-d'],
            'from' => ['required', 'date_format:H:i'],
            'to' => ['required', 'date_format:H:i', 'after:from'],
            'reason' => ['required', 'string', 'max:120'],
        ]);
        $tz = $this->tz();
        $from = CarbonImmutable::parse($data['date'].' '.$data['from'], $tz)->utc();
        $to = CarbonImmutable::parse($data['date'].' '.$data['to'], $tz)->utc();

        $clash = SlotHold::query()->where('holder', 'pro')->where('holder_id', (int) $data['professional_id'])
            ->where('slot_minute', '>=', $from->toDateTimeString())->where('slot_minute', '<', $to->toDateTimeString())
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()->utc()->toDateTimeString()))
            ->exists();
        if ($clash) {
            throw ValidationException::withMessages(['from' => __('beauty::desk.block.clash')]);
        }

        ProfessionalBlock::query()->create([
            'professional_id' => (int) $data['professional_id'], 'starts_at' => $from->toDateTimeString(), 'ends_at' => $to->toDateTimeString(),
            'reason' => $data['reason'], 'created_by' => $request->user()?->id,
        ]);

        return redirect()->route('beauty.blocks')->with('saved', __('beauty::desk.block.saved'));
    }

    public function destroy(ProfessionalBlock $block): RedirectResponse
    {
        $block->delete();

        return redirect()->route('beauty.blocks')->with('saved', __('beauty::desk.block.removed'));
    }

    private function tz(): string
    {
        return (string) (BranchProfile::query()->where('branch_id', CompanyContext::branchId())->value('timezone') ?: 'Asia/Dhaka');
    }
}
