{{--
    ⭐ C7 — কোটেশনের পাতায় CRM-এর অংশ: গ্রাহকের অনলাইন উত্তরের লিংক ([[QuoteLinkController]], [[CrmPanels]])।
--}}
@php
    $links = \App\Modules\Crm\Models\QuoteLink::query()->where('quotation_id', $quotation->id)->orderByDesc('id')->limit(5)->get();
    $live = $links->first(fn ($l) => $l->isLive());
    $open = in_array($quotation->status, \App\Modules\Crm\Services\QuoteLinks::OPEN, true);
    $roads = collect(\App\Modules\Crm\Http\Controllers\QuoteLinkController::ROADS)
        ->mapWithKeys(fn ($r) => [$r => __('crm::quote.roads.' . $r)])->all();
@endphp
@can('crm.quote.share')
<section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
    <h2 class="mb-2 font-semibold">{{ __('crm::quote.panel_title') }}</h2>
    <p class="mb-3 text-xs text-(--color-ink-muted)">{{ __('crm::quote.panel_note') }}</p>

    @if (session('quote_link'))
        <p class="mb-3 text-sm">{{ __('crm::quote.copy_once') }}
            <code class="mt-1 block break-all rounded-(--radius-field) bg-(--color-surface-muted) px-2 py-1">{{ session('quote_link') }}</code></p>
    @endif

    @if ($live)
        <p class="mb-2 text-sm">{{ __('crm::quote.live_until', ['date' => $live->expires_at->format('d M Y')]) }}
            · {{ $live->opened_at ? __('crm::quote.opened_at', ['at' => $live->opened_at->format('d M H:i')]) : __('crm::quote.not_opened') }}</p>
    @endif

    {{-- ⭐ দ্বিতীয় ফাঁক ৭ — কতবার খোলা, মোট কতক্ষণ ([[DocViews::forQuotation()]]) --}}
    @isset($seen)
        <p data-quote-seen class="mb-2 text-sm">{{ $seen['views'] > 0
            ? __('crm::doc.quote_seen', ['n' => $seen['views'], 'm' => intdiv($seen['seconds'], 60), 's' => $seen['seconds'] % 60, 'at' => $seen['last']?->format('d M H:i')])
            : __('crm::doc.not_opened') }}</p>
    @endisset

    @foreach ($links->whereNotNull('answered_at') as $done)
        <p class="mb-1 text-sm">{{ $done->answer === 'accepted' ? __('crm::quote.said_yes', ['name' => $done->signer_name]) : __('crm::quote.said_no', ['name' => $done->signer_name]) }}
            · {{ $done->answered_at->format('d M Y H:i') }}</p>
    @endforeach

    @if ($open)
        <div class="flex flex-wrap items-end gap-2">
            <form method="POST" action="{{ route('crm.quote.link', $quotation->id) }}" class="flex items-end gap-2">
                @csrf
                <x-ui.select name="road" id="quote-road" :label="__('crm::quote.road')" :options="$roads" selected="copy" required />
                <x-ui.button type="submit" tone="primary">{{ $live ? __('crm::quote.make_again') : __('crm::quote.make') }}</x-ui.button>
            </form>
            @if ($live)
                <form method="POST" action="{{ route('crm.quote.revoke', $quotation->id) }}">
                    @csrf
                    <x-ui.button type="submit" tone="danger">{{ __('crm::quote.revoke') }}</x-ui.button>
                </form>
            @endif
        </div>
    @endif
</section>
@endcan
