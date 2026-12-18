<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers\Retention;

use App\Core\Engines\Retention\RetentionEngine;
use App\Core\Services\MenuBuilder;
use App\Core\Support\PerPage;
use App\Http\Controllers\Controller;
use App\Modules\Beauty\Models\Review;
use App\Modules\Beauty\Retention\BeautyRetentionSource;
use App\Modules\Beauty\Retention\LapsedGuests;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ বিউটি B4 — গ্রাহক ধরে রাখার পর্দা: মতামতের তালিকা (শাখার দেয়ালসহ) আর হারিয়ে যাওয়া গ্রাহক (৬০/৯০/১২০ দিন) এক ক্লিকে ডাকা।
 * ⓘ পাঠানো কেবল [[RetentionEngine]] দিয়ে — সম্মতি ছাড়া বিজ্ঞাপন নয়, একজনকে দিনে একবার।
 */
final class RetentionController extends Controller
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public function reviews(Request $request): View
    {
        $bad = $request->boolean('bad');
        $base = Review::query()->answered()->when($bad, fn ($q) => $q->where('rating', '<=', Review::BAD_AT_MOST));
        $rows = (clone $base)->with([])->orderByDesc('answered_at')->paginate(PerPage::of())->withQueryString();

        return view('beauty::retention.reviews', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => $rows,
            'bad' => $bad,
            'average' => (clone $base)->avg('rating'),
            'asked' => Review::query()->count(),
            'names' => \App\Modules\Customer\Models\Customer::query()->whereKey($rows->getCollection()->pluck('customer_id')->all())->get()->keyBy('id'),
        ]);
    }

    public function lapsed(Request $request, LapsedGuests $lapsed): View
    {
        $band = (int) $request->query('band', (string) LapsedGuests::BANDS[0]);
        $band = in_array($band, LapsedGuests::BANDS, true) ? $band : LapsedGuests::BANDS[0];

        return view('beauty::retention.lapsed', [
            'menu' => $this->menu->forUser($request->user()),
            'band' => $band,
            'rows' => $lapsed->query($band)->paginate(PerPage::of())->withQueryString(),
        ]);
    }

    public function call(Request $request, LapsedGuests $lapsed, BeautyRetentionSource $source, RetentionEngine $engine): RedirectResponse
    {
        $data = $request->validate([
            'band' => ['required', 'integer', Rule::in(LapsedGuests::BANDS)],
            'body' => ['required', 'string', 'max:300'],
        ]);
        $ids = $lapsed->query((int) $data['band'])->limit(LapsedGuests::MAX_SEND)->pluck('customers.id')->map(fn ($id) => (int) $id)->all();
        $tally = $engine->sendAll($source->lapsedNudges($ids, trim($data['body']), CarbonImmutable::today()));

        return back()->with('status', __('beauty::retention.called', [
            'sent' => $tally['sent'] ?? 0, 'no_consent' => $tally['no_consent'] ?? 0,
            'no_phone' => $tally['no_phone'] ?? 0, 'already' => $tally['already'] ?? 0,
        ]));
    }
}
