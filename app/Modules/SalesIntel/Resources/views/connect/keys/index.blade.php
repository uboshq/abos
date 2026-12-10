{{-- ⭐ API ও সংযোগ — নমুনা v4-এর পর্দা ১৯ (মালিক, ৫ ডিসেম্বর ২০২৬): চাবির তালিকা, আজ পাঠানো/ফেরানো, একটা পাঠানোর নমুনা, আজ ফেরানোগুলো --}}
@php
    use App\Modules\SalesIntel\Http\Controllers\Connect\ApiKeyController;

    $columns = [
        // ⓘ পরীক্ষার চাবি নামের পাশে চিহ্নসহ — আসল চাবির সাথে গুলিয়ে না যায় (নমুনা v6-এর পর্দা ২৭)
        ['key' => 'name', 'label' => __('sales_intel::field.name'),
         'render' => fn ($k) => new \Illuminate\Support\HtmlString(e($k->name.' · ••••'.$k->last_four).($k->is_test
            ? ' <span class="ms-1 inline-flex rounded-full bg-(--color-badge-info-bg) px-2 py-0.5 text-xs font-semibold text-(--color-badge-info-ink)">'.e(__('sales_intel::connect.test_badge')).'</span>' : ''))],
        ['key' => 'owner', 'label' => __('sales_intel::connect.field.whose'), 'width' => '12rem',
         'render' => fn ($k) => $k->distributor ? $k->distributor->code.' · '.$k->distributor->name : __('sales_intel::connect.head_office')],
        ['key' => 'scopes', 'label' => __('sales_intel::connect.field.scopes'), 'render' => fn ($k) => ApiKeyController::scopeLine($k).(empty($k->asked_scopes) ? '' : ' · '.__('sales_intel::connect.consent.less_short'))],
        ['key' => 'last_used', 'label' => __('sales_intel::connect.field.last_used'), 'width' => '10rem',
         'render' => fn ($k) => $k->last_used_at?->format('d-m-Y H:i') ?? '—'],
        ['key' => 'sent', 'label' => __('sales_intel::connect.field.sent_today'), 'width' => '7rem', 'align' => 'end', 'render' => fn ($k) => $k->sent_today],
        ['key' => 'refused', 'label' => __('sales_intel::connect.field.refused_today'), 'width' => '7rem', 'align' => 'end',
         'render' => fn ($k) => $k->refused_today > 0 ? new \Illuminate\Support\HtmlString('<span class="font-semibold text-(--color-badge-danger-ink)">'.$k->refused_today.'</span>') : '0'],
        // ⭐ Google Sheet-এর শেষ টানা (মালিক, ৭ ডিসেম্বর ২০২৬) — কবে, কত ঢুকল, কিছু থামলে বা পরে বদলালে কতটা
        ['key' => 'sheet', 'label' => __('sales_intel::connect.sheet.column'), 'width' => '14rem',
         'render' => fn ($k) => view('sales_intel::connect.keys.sheet-state', ['key' => $k])],
        // ⭐ ইমেইলে ফাইল (পরিকল্পনার গ-৭) — সংযোগের নিজের ঠিকানা; সার্ভারে ইনবক্স না থাকলে কেন নেই
        ['key' => 'mail', 'label' => __('sales_intel::connect.mail.address'), 'width' => '16rem',
         'render' => fn ($k) => $k->mail_name === null ? '—' : ($k->mailAddress() !== null
            ? new \Illuminate\Support\HtmlString('<span class="font-mono text-xs break-all select-all" translate="no">'.e($k->mailAddress()).'</span>')
            : new \Illuminate\Support\HtmlString('<span class="text-xs text-(--color-ink-muted)">'.e(__('sales_intel::connect.mail.address_off')).'</span>'))],
        ['key' => 'status', 'label' => __('sales_intel::field.status'), 'width' => '7rem',
         'render' => fn ($k) => view('sales_intel::connect.keys.state-badge', ['key' => $k])],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('sales_intel::menu.api') }}</x-slot:title>

    @if (session('saved'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    @if ($token && $token['token'])
        {{-- ⛔ চাবির লেখা কেবল এখানে, একবার — পাতা ছাড়লে আর দেখা যায় না --}}
        <section role="alert" data-boxed class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-badge-pending-bg) p-4">
            <h2 class="text-sm font-semibold text-(--color-badge-pending-ink)">{{ __('sales_intel::connect.token_once', ['name' => $token['name']]) }}</h2>
            <p class="mt-1 text-sm text-(--color-badge-pending-ink)">{{ __('sales_intel::connect.token_keep') }}</p>
            <code class="mt-2 block select-all rounded-(--radius-field) bg-(--color-surface-card) px-3 py-2 font-mono text-sm break-all" translate="no">{{ $token['token'] }}</code>
            @if (! empty($token['webhook_secret']))
                <h3 class="mt-3 text-sm font-semibold text-(--color-badge-pending-ink)">{{ __('sales_intel::connect.webhook.secret_once') }}</h3>
                <code class="mt-2 block select-all rounded-(--radius-field) bg-(--color-surface-card) px-3 py-2 font-mono text-sm break-all" translate="no">{{ $token['webhook_secret'] }}</code>
            @endif
        </section>
    @endif

    @if (! empty($token['consent_link']))
        {{-- ⭐ ডিপোর সম্মতির লিংক (নমুনা v6-এর পর্দা ২৪) — একবারই দেখায়; হারালে সারির মেনুতে "নতুন সম্মতির লিংক" --}}
        <section role="status" data-boxed class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-badge-info-bg) p-4">
            <h2 class="text-sm font-semibold text-(--color-badge-info-ink)">{{ __('sales_intel::connect.consent_link') }} — {{ $token['name'] }}</h2>
            <p class="mt-1 text-sm text-(--color-badge-info-ink)">{{ __('sales_intel::connect.consent_link_info') }}</p>
            <code class="mt-2 block select-all rounded-(--radius-field) bg-(--color-surface-card) px-3 py-2 font-mono text-sm break-all" translate="no">{{ $token['consent_link'] }}</code>
        </section>
    @endif

    <x-ui.filter-layout :filters="$filters" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('sales_intel::menu.api')"
                :count="trans_choice('sales_intel::connect.key_count', $keys->total(), ['count' => $keys->total()])"
                :columns="$columns" :search-placeholder="__('sales_intel::connect.key_search')"
                :sort="\App\Core\ListFilter\ListSort::labels(['name_az', 'newest'])" :facets="$filters">
                <x-slot:actions>
                    <x-ui.button tone="primary" icon="plus" :href="route('sales_intel.connect.keys.create')">{{ __('sales_intel::connect.new_key') }}</x-ui.button>
                </x-slot:actions>
            </x-ui.toolbar>
        </form>

        <x-ui.table :compact="\App\Core\Support\Ui::compact()"
            :empty="$q ? __('core.empty.no_results') : __('sales_intel::connect.no_keys')"
            :rows="$keys" :columns="$columns"
            :row-menu="fn ($k) => view('sales_intel::connect.keys.row-menu', ['key' => $k])" />
        <x-ui.pager :rows="$keys" />
        <x-ui.list-totals :rows="$keys" />
    </div>
    </x-ui.filter-layout>

    <div class="mt-4 grid gap-4 lg:grid-cols-2">
        <section data-boxed class="min-w-0 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="text-base font-semibold">{{ __('sales_intel::connect.sample_title') }}</h2>
            <p class="mt-1 text-sm text-(--color-ink-muted)">{{ __('sales_intel::connect.sample_note') }}</p>
            <pre tabindex="0" aria-label="{{ __('sales_intel::connect.sample_title') }}" class="mt-3 overflow-x-auto focus-visible:outline-2 focus-visible:outline-offset-2 rounded-(--radius-field) bg-(--color-surface-sunken) p-3 font-mono text-xs leading-relaxed" translate="no">POST {{ url('/api/v1/sales-intel/ext/entries') }}
Authorization: Bearer abos_si_••••••••
Idempotency-Key: RT-{{ now()->format('Y-m-d') }}-IMS-0001

{ "kind": "secondary", "entry_date": "{{ now()->format('Y-m-d') }}",
  "distributor": "D-0217", "sr": "SR-0142",
  "lines": [ { "product": "P-1001", "qty": 228, "qty_returned": 0 } ] }</pre>
            {{-- ⭐ পুরো API নথি (পরিকল্পনার গ-৯, নমুনা v6-এর পর্দা ২৭) — স্থির ফাইল, নতুন খোলা ঠিকানা নয় --}}
            <p class="mt-3 text-sm">
                <a href="{{ asset('docs/sales-intel-openapi.yaml') }}" download class="font-semibold text-(--color-link) underline underline-offset-2 hover:no-underline focus-visible:outline-2 focus-visible:outline-offset-2">{{ __('sales_intel::connect.docs_link') }}</a>
            </p>
            <p class="mt-1 text-xs text-(--color-ink-muted)">{{ __('sales_intel::connect.docs_note') }}</p>
            <p class="mt-2 text-sm"><a href="{{ route('sales_intel.connect.docs') }}" class="font-semibold text-(--color-link) underline underline-offset-2 hover:no-underline focus-visible:outline-2 focus-visible:outline-offset-2">{{ __('sales_intel::connect.docs_page') }}</a></p>
        </section>

        <section data-boxed class="min-w-0 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="text-base font-semibold">{{ trans_choice('sales_intel::connect.refused_title', $refused->count(), ['count' => $refused->count()]) }}</h2>
            @forelse ($refused as $call)
                <div @class(['mt-3 flex items-start gap-3', 'border-t border-(--color-border) pt-3' => ! $loop->first])>
                    <span aria-hidden="true" class="grid size-7 shrink-0 place-items-center rounded-full bg-(--color-badge-danger-bg) text-sm font-bold text-(--color-badge-danger-ink)">!</span>
                    <div class="min-w-0 text-sm">
                        <b class="tabular-nums">{{ $call->created_at->format('H:i') }} · {{ $call->key?->name }} · {{ $call->method }} {{ $call->status }}</b>
                        <p class="text-(--color-ink-muted) break-words">{{ $call->error ?: '—' }}</p>
                    </div>
                </div>
            @empty
                <p class="mt-2 text-sm text-(--color-ink-muted)">{{ __('sales_intel::connect.none_refused') }}</p>
            @endforelse
        </section>
    </div>

    {{-- ⭐ আজ ইমেইলে যা এল (পরিকল্পনার গ-৭) — ঢুকেছে / অপেক্ষায় / থেমেছে / ফেরানো, কারণসহ --}}
    <section data-boxed class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="text-base font-semibold">{{ trans_choice('sales_intel::connect.mail.receipts_title', $receipts->count(), ['count' => $receipts->count()]) }}</h2>
        @forelse ($receipts as $mail)
            @php
                $tone = match ($mail->result) {
                    'landed' => 'bg-(--color-badge-success-bg) text-(--color-badge-success-ink)',
                    'waiting', 'already' => 'bg-(--color-badge-pending-bg) text-(--color-badge-pending-ink)',
                    default => 'bg-(--color-badge-danger-bg) text-(--color-badge-danger-ink)',
                };
            @endphp
            <div @class(['mt-3 flex items-start gap-3', 'border-t border-(--color-border) pt-3' => ! $loop->first])>
                <span class="inline-flex shrink-0 rounded-full px-2 py-0.5 text-xs font-semibold {{ $tone }}">{{ __('sales_intel::connect.mail.state.'.$mail->result) }}</span>
                <div class="min-w-0 text-sm">
                    <b class="tabular-nums">{{ $mail->created_at->format('H:i') }} · {{ $mail->key?->name }} · <span translate="no">{{ $mail->sender }}</span></b>
                    @if ($mail->subject)<span class="text-(--color-ink-muted)"> — {{ $mail->subject }}</span>@endif
                    @foreach ((array) $mail->detail as $line)
                        <p class="text-(--color-ink-muted) break-words">{{ $line }}</p>
                    @endforeach
                </div>
            </div>
        @empty
            <p class="mt-2 text-sm text-(--color-ink-muted)">{{ __('sales_intel::connect.mail.none_today') }}</p>
        @endforelse
    </section>
</x-layouts.app>
