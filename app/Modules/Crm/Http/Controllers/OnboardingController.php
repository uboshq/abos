<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Modules\Crm\Models\Onboarding;
use App\Modules\Crm\Services\Onboardings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ চালু করার সারি — প্রতিটা নতুন দোকান এক কার্ডে, পাঁচ ধাপে; একই ধাপে বেশি দিন থাকলে লাল (মালিক, ২২ ডিসেম্বর ২০২৬, সিদ্ধান্ত ৬ ক)।
 * ⓘ দেখা আর এগোনো যাচাইয়ের সবটা দেখার চাবিতে (`crm.visit.view_all` — ম্যানেজার), মাঠের যাচাইকারী নয়।
 */
final class OnboardingController implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu, private readonly Onboardings $onboardings) {}

    public static function middleware(): array
    {
        return [new Middleware('can:crm.visit.view_all')];
    }

    public function index(Request $request): View
    {
        $rows = Onboarding::query()->with('visit:id,public_id,document_no,phone,whatsapp,offered_price')
            ->orderByRaw('CASE WHEN step >= ? THEN 1 ELSE 0 END', [Onboarding::LAST])->orderBy('agreed_at')->limit(300)->get();

        return view('crm::onboarding.index', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => $rows,
            'stuck' => $this->onboardings->stuckDays(),
        ]);
    }

    public function next(Request $request, string $onboarding): RedirectResponse
    {
        $row = Onboarding::query()->where('public_id', $onboarding)->firstOrFail();
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500'], 'from' => ['nullable', 'integer', 'min:1', 'max:'.Onboarding::LAST]]);
        $row = $this->onboardings->advance($row, $data['note'] ?? null, isset($data['from']) ? (int) $data['from'] : null);

        return redirect()->route('crm.onboarding.index')->with('status', __('crm::onboarding.moved', ['shop' => $row->shop_name, 'step' => __('crm::onboarding.step_'.$row->step)]));
    }
}
