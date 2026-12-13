{{--
    ⭐ একটা দাম বদলের কাগজ (PCH) — কে কবে কোন পণ্যের কোন দাম চেয়েছিলেন, কোনটা বসেছে, কোনটা কেন বাদ ([[PriceChangeController::show()]])।
    ⓘ ছাপা = এই পাতা `?export=print` — কেন্দ্রীয় ছাঁচে কোম্পানির প্যাড, সইয়ের রেখা ([[ReportPaper]])।
--}}
@php
    $t = fn (string $k, array $r = []) => __('sales::price_change.'.$k, $r);
    $lineWord = fn (\App\Modules\Sales\Models\PriceChangeLine $l): string => match ($l->status) {
        \App\Modules\Sales\Models\PriceChangeLine::APPLIED => $t('line_applied'),
        \App\Modules\Sales\Models\PriceChangeLine::SKIPPED => $t('line_skipped'),
        default => $t('line_waiting'),
    };

    \App\Core\Support\ReportPaper::capture(
        $t('doc').' · '.$doc->document_no,
        (string) $doc->created_at?->format('d-m-Y'),
        [
            $t('reason').': '.$doc->reason,
            $t('asked_by').': '.($doc->requester?->name ?? ''),
            $t('state').': '.strip_tags(view('sales::price_change.partials.state', ['doc' => $doc])->render()),
        ],
        [
            [$t('col_product'), false],
            [$t('col_cost'), true],
            [$t('col_old'), true],
            [$t('col_new'), true],
            [$t('col_change'), true],
            [$t('col_state'), false],
        ],
        $doc->lines->map(fn ($l) => ['cells' => [
            trim(($l->product?->name() ?? '').' · '.($l->product?->code ?? '')),
            $l->cost === null ? '' : \App\Core\Support\Money::format((string) $l->cost),
            \App\Core\Support\Money::format((string) $l->old_price),
            \App\Core\Support\Money::format((string) $l->new_price),
            $l->changeText(),
            trim($lineWord($l).($l->note ? ' — '.$l->note : '')),
        ]])->values()->all(),
    );
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $doc->document_no }}</x-slot:title>
    <x-page-css name="price-change" />

    <div data-pch>
        <div class="ph">
            <h1 data-page-title>{{ $t('doc') }} · <span class="num">{{ $doc->document_no }}</span></h1>
            @include('sales::price_change.partials.state', ['doc' => $doc])
            <span class="sp"></span>
            <a class="btn" href="{{ route('sales.price_change.index') }}">{{ $t('papers') }}</a>
            <a class="btn" href="{{ route('sales.price_change.show', ['change' => $doc, 'export' => 'print']) }}" target="_blank" rel="noopener">
                <x-ui.licon name="printer" :size="18" />{{ $t('print') }}
            </a>
        </div>

        {{-- ⓘ সই/বাতিল ফিরিয়ে দিলে কারণটা এখানে ([[ARefusalNobodyEverSawTest]]) --}}
        <x-ui.errors />

        <section class="card box" style="margin-bottom: 12px">
            <dl class="kv num">
                <dt>{{ $t('date') }}</dt><dd>{{ $doc->created_at?->format('d-m-Y H:i') }}</dd>
                <dt>{{ $t('asked_by') }}</dt><dd>{{ $doc->requester?->name }}</dd>
                <dt>{{ $t('products') }}</dt><dd>{{ $doc->lines_count }}</dd>
                <dt>{{ $t('reason') }}</dt><dd>{{ $doc->reason }}</dd>
            </dl>
        </section>

        <section class="card listcard">
            <div class="tw">
                <table class="ui-lines grid num">
                    <thead>
                        <tr>
                            <th scope="col">{{ $t('col_product') }}</th>
                            <th scope="col" class="r">{{ $t('col_cost') }}</th>
                            <th scope="col" class="r">{{ $t('col_old') }}</th>
                            <th scope="col" class="r">{{ $t('col_new') }}</th>
                            <th scope="col" class="r">{{ $t('col_change') }}</th>
                            <th scope="col">{{ $t('col_state') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($doc->lines as $line)
                            @php($up = bccomp((string) $line->new_price, (string) $line->old_price, 4) > 0)
                            <tr>
                                <td><b>{{ $line->product?->name() }}</b> <small class="muted">{{ $line->product?->code }}</small></td>
                                <td class="r">{{ $line->cost === null ? '—' : \App\Core\Support\Money::format((string) $line->cost) }}</td>
                                <td class="r">{{ \App\Core\Support\Money::format((string) $line->old_price) }}</td>
                                <td class="r"><b>{{ \App\Core\Support\Money::format((string) $line->new_price) }}</b></td>
                                <td class="r"><span class="dl {{ $up ? 'up' : 'down' }}">{{ $line->changeText() }}</span>@if ($line->belowCost()) <span class="tag t-r">{{ $t('loss_mark') }}</span>@endif</td>
                                <td>
                                    <span @class(['tag', 't-g' => $line->status === 'applied', 't-r' => $line->status === 'skipped', 't-a' => $line->status === 'waiting'])>{{ $lineWord($line) }}</span>
                                    @if ($line->note)<div class="muted" style="font-size: 12.5px">{{ $line->note }}</div>@endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($doc->skipped_count > 0)
                <div class="lfoot2"><span>{{ $t('skipped_note') }}</span></div>
            @endif
        </section>
    </div>
</x-layouts.app>
