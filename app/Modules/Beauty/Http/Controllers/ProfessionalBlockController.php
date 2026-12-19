<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\ProfessionalBlock;
use App\Modules\Beauty\Models\SlotHold;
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

        return view('beauty::booking.blocks', [
            'menu' => $this->menu->forUser($request->user()),
            'pros' => Professional::query()->where('active', true)->orderBy('display_name')->pluck('display_name', 'id')->all(),
            'blocks' => ProfessionalBlock::query()->where('ends_at', '>=', now()->utc()->toDateTimeString())->orderBy('starts_at')->limit(200)->get()
                ->map(fn (ProfessionalBlock $b) => [
                    'model' => $b,
                    'pro' => (string) Professional::query()->whereKey($b->professional_id)->value('display_name'),
                    'from' => CarbonImmutable::parse((string) $b->getRawOriginal('starts_at'), 'UTC')->setTimezone($tz),
                    'to' => CarbonImmutable::parse((string) $b->getRawOriginal('ends_at'), 'UTC')->setTimezone($tz),
                ]),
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
