{{--
    ⭐ পণ্য ও দাম › দাম বদল (খ) — পাঠানোর পরের পাতা আর দাম বদলের কাগজগুলো; নমুনা `দাম-বদল-নমুনা.html` #b ([[PriceChangeController::index()]])।
--}}
@php
    $t = fn (string $k, array $r = []) => __('sales::price_change.'.$k, $r);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $t('papers') }}</x-slot:title>
    <x-page-css name="price-change" />

    <div data-pch>
        <div class="ph">
            <h1 data-page-title>{{ $t('products_and_prices') }} · {{ $t('title') }}</h1>
            <span class="sp"></span>
            @if ($canCreate)
                <a class="btn pri" href="{{ route('sales.price_change.create') }}"><x-ui.licon name="file-plus" :size="18" />{{ $t('new') }}</a>
            @endif
        </div>

        @if ($sent !== null)
            @php($sentPending = $sent->shownStatus() === \App\Modules\Sales\Models\PriceChange::PENDING)
            <div class="ok {{ $sentPending ? 'wait' : '' }}" role="status" style="margin-bottom: 12px">
                <x-ui.licon name="check" :size="28" />
                <span>
                    @if ($sentPending)
                        <b class="num">{{ $t('waiting_banner', ['no' => $sent->document_no]) }}</b><br>
                        {{ $t('waiting_line', ['n' => $sent->lines_count, 'who' => $signer ?? '—']) }}
                    @else
                        <b class="num">{{ $t('applied_banner', ['no' => $sent->document_no]) }}</b><br>
                        {{ $t('applied_line', ['n' => $sent->lines_count - $sent->skipped_count]) }}
                    @endif
                </span>
                <span class="sp"></span>
                <a class="btn" href="{{ route('sales.price_change.show', $sent) }}">{{ $t('see_paper') }}</a>
                <a class="btn" href="{{ route('sales.price_change.show', ['change' => $sent, 'export' => 'print']) }}" target="_blank" rel="noopener">{{ $t('print') }}</a>
            </div>
        @endif

        <section class="card listcard">
            <div class="fbar2">
                <b>{{ $t('papers') }}</b>
                <span class="sp"></span>
                @if ($waitingCount > 0)
                    <span class="tag t-a">{{ $t('n_waiting', ['n' => $waitingCount]) }}</span>
                @endif
            </div>
            {{-- ⭐ ছাঁকনি — অবস্থা, তারিখ, খোঁজা (মালিক, ২১ ডিসেম্বর ২০২৬) --}}
            <form method="GET" class="fbar2" data-price-change-filter>
                <input type="search" name="q" value="{{ $filter['q'] ?? '' }}" placeholder="{{ $t('filter_find') }}" aria-label="{{ $t('filter_find') }}">
                <select name="state" aria-label="{{ $t('filter_state') }}">
                    <option value="">{{ $t('filter_all') }}</option>
                    @foreach (['pending', 'applied', 'partly', 'rejected', 'cancelled'] as $st)
                        <option value="{{ $st }}" @selected(($filter['state'] ?? '') === $st)>{{ $st === 'partly' ? $t('filter_partly') : $t('state_'.$st) }}</option>
                    @endforeach
                </select>
                <input type="date" name="from" value="{{ $filter['from'] ?? '' }}" aria-label="{{ $t('filter_from') }}">
                <input type="date" name="to" value="{{ $filter['to'] ?? '' }}" aria-label="{{ $t('filter_to') }}">
                <button type="submit" class="btn">{{ $t('filter_show') }}</button>
            </form>
            <div class="tw">
                <table class="ui-lines grid num">
                    <thead>
                        <tr>
                            <th scope="col">{{ $t('col_doc') }}</th>
                            <th scope="col">{{ $t('col_date') }}</th>
                            <th scope="col">{{ $t('col_note') }}</th>
                            <th scope="col" class="r">{{ $t('col_products') }}</th>
                            <th scope="col">{{ $t('col_by') }}</th>
                            <th scope="col">{{ $t('col_state') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($papers as $paper)
                            <tr @class(['ch' => $paper->shownStatus() === \App\Modules\Sales\Models\PriceChange::PENDING])>
                                <td><a href="{{ route('sales.price_change.show', $paper) }}"><b>{{ $paper->document_no }}</b></a></td>
                                <td>{{ $paper->created_at?->format('d-m-Y') }}</td>
                                <td>{{ \Illuminate\Support\Str::limit((string) $paper->reason, 80) }}</td>
                                <td class="r">{{ $paper->lines_count }}</td>
                                <td>{{ $paper->requester?->name }}</td>
                                <td>@include('sales::price_change.partials.state', ['doc' => $paper])</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="muted">{{ $t('none') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="lfoot2"><span>{{ $t('skipped_note') }}</span></div>
        </section>

        <x-ui.list-totals :rows="$papers" />

        <div style="margin-top: 10px">{{ $papers->links() }}</div>
    </div>
</x-layouts.app>
