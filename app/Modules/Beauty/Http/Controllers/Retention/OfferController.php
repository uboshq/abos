<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Http\Controllers\Retention;

use App\Core\Engines\Retention\RetentionEngine;
use App\Core\Services\ListExport;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Beauty\Models\RetentionOffer;
use App\Modules\Beauty\Retention\BeautyOffers;
use App\Modules\Beauty\Retention\LapsedGuests;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ বিউটি — অফারের পর্দা ([[BeautyOffers]]): পাঠানো অফার আর তার ফল ("ফিরেছেন" = মেয়াদের ভেতরে বুকিং, কুপন খাটল কি),
 *   আর হারানো তালিকা থেকে বাছা গ্রাহকদের ফেরানোর অফার।
 * ⓘ পাঠানো কেবল [[RetentionEngine]] দিয়ে — সম্মতি ছাড়া নয়, একজনকে ৯০ দিনে একবার, SMS আউটবক্সে।
 */
final class OfferController extends Controller
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public function index(Request $request, BeautyOffers $offers): View
    {
        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'occasion' => ['nullable', Rule::in([RetentionOffer::BIRTHDAY, RetentionOffer::ANNIVERSARY, RetentionOffer::LAPSED])],
        ]);
        $to = filled($data['to'] ?? null) ? CarbonImmutable::parse((string) $data['to']) : CarbonImmutable::today();
        $from = filled($data['from'] ?? null) ? CarbonImmutable::parse((string) $data['from']) : $to->subDays(89);
        if ($from->greaterThan($to) || $from->diffInDays($to) > 366) {
            $from = $to->subDays(89);
        }
        $occasion = $data['occasion'] ?? null;
        $result = $offers->results($from, $to, $occasion);

        $this->capture($result['rows'], $from, $to);

        return view('beauty::retention.offers', [
            'menu' => $this->menu->forUser($request->user()),
            'from' => $from, 'to' => $to, 'occasion' => $occasion,
            'rows' => $result['rows'], 'by' => $result['by'],
            'greetReady' => $offers->hasSomethingToGive(BeautyOffers::GREET),
            'winbackReady' => $offers->hasSomethingToGive(BeautyOffers::LAPSED),
        ]);
    }

    public function winback(Request $request, BeautyOffers $offers, RetentionEngine $engine): RedirectResponse
    {
        $data = $request->validate([
            'band' => ['required', 'integer', Rule::in(LapsedGuests::BANDS)],
            'pick' => ['required', 'array', 'min:1', 'max:'.LapsedGuests::MAX_SEND],
            'pick.*' => ['required', 'uuid'],
        ]);
        if (! $offers->hasSomethingToGive(BeautyOffers::LAPSED)) {
            throw ValidationException::withMessages(['pick' => __('beauty::retention.offer.not_set')]);
        }

        // ⓘ কেবল এই দাগের হারানো গ্রাহক — অন্য কারো public_id পাঠালে বাদ
        $ids = app(LapsedGuests::class)->query((int) $data['band'])
            ->whereIn('customers.public_id', array_values(array_unique($data['pick'])))
            ->where('customers.company_id', CompanyContext::id())
            ->pluck('customers.id')->map(fn ($id) => (int) $id)->all();
        $tally = $engine->sendAll($offers->lapsedNudges($ids, CarbonImmutable::now()));

        return back()->with('status', __('beauty::retention.offer.sent', [
            'sent' => $tally['sent'] ?? 0, 'no_consent' => $tally['no_consent'] ?? 0, 'no_phone' => $tally['no_phone'] ?? 0,
            'skipped' => ($tally['skipped'] ?? 0) + ($tally['already'] ?? 0),
        ]));
    }

    /** @param list<array<string, mixed>> $rows */
    private function capture(array $rows, CarbonImmutable $from, CarbonImmutable $to): void
    {
        $export = app(ListExport::class);
        if (! $export->wanted()) {
            return;
        }

        $export->describe(['title' => __('beauty::retention.offer.title'), 'title_en' => '', 'period' => $from->format('d/m/Y').' – '.$to->format('d/m/Y'), 'facts' => []]);
        $export->capture([
            ['key' => 'sent_at', 'label' => __('beauty::retention.offer.sent_at'), 'render' => null],
            ['key' => 'occasion', 'label' => __('beauty::retention.offer.occasion'), 'render' => null],
            ['key' => 'customer', 'label' => __('beauty::retention.offer.customer'), 'render' => null],
            ['key' => 'percent', 'label' => __('beauty::retention.offer.percent_col'), 'render' => null],
            ['key' => 'coupon', 'label' => __('beauty::retention.offer.coupon_col'), 'render' => null],
            ['key' => 'valid_to', 'label' => __('beauty::retention.offer.valid_to'), 'render' => null],
            ['key' => 'returned', 'label' => __('beauty::retention.offer.returned'), 'render' => null],
        ], $rows, fn (array $row, array $column): string => match ($column['key']) {
            'sent_at' => $row['sent_at']->format('d/m/Y'),
            'occasion' => (string) __('beauty::retention.offer.occasions.'.$row['occasion']),
            'percent' => $row['percent'] > 0 ? $row['percent'].'%' : '',
            'coupon' => ! $row['coupon'] ? '' : (string) __($row['coupon_used'] ? 'beauty::retention.offer.used' : 'beauty::retention.offer.not_used'),
            'valid_to' => $row['valid_to']->format('d/m/Y'),
            'returned' => $row['returned_at']?->format('d/m/Y') ?? '',
            default => (string) ($row[$column['key']] ?? ''),
        });
    }
}
