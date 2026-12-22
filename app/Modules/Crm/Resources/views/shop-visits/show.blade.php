{{--
    ⭐ একটা দোকান যাচাই — কাগজের ছয় ভাগ পড়ার মতো করে, উত্তর প্রশ্নের সেদিনের লেখায় ([[ShopVisitController::show()]])।
    ⓘ ছবি নিজের দরজা দিয়ে ([[ShopVisitController::photo()]]) — যাচাই দেখার চাবিতেই, সংযুক্তির সাধারণ দরজায় নয়।
--}}
@php
    $box = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $dl = 'grid grid-cols-1 gap-x-6 gap-y-2 text-sm sm:grid-cols-[12rem_1fr]';
    $tone = ['hot' => 'danger', 'warm' => 'pending', 'cold' => 'draft'];
    $dash = fn ($v) => filled($v) ? $v : '—';
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $visit->document_no }} · {{ $visit->shop_name }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :more="[
            ['label' => __('crm::page.more.print'), 'url' => request()->fullUrlWithQuery(['print' => 1]), 'icon' => 'printer', 'blank' => true],
            ['label' => __('crm::page.more.list'), 'url' => route('crm.shop_visit.index'), 'icon' => 'list'],
        ]" :title="$visit->document_no.' · '.$visit->shop_name" :subtitle="__('crm::shop_visit.show_h')">
            <x-slot:actions>
                <x-ui.button :href="route('crm.shop_visit.index')">{{ __('crm::shop_visit.title') }}</x-ui.button>
                @if ($mayEdit)
                    <x-ui.button :href="route('crm.shop_visit.edit', $visit->public_id)" data-shop-visit-edit>{{ __('crm::shop_visit.edit') }}</x-ui.button>
                @endif
                {{-- ⭐ প্রস্তাবের কাগজ — যাচাইয়ের উত্তর থেকে নিজে (মালিক, ২২ ডিসেম্বর ২০২৬, সিদ্ধান্ত ৬ ক) --}}
                <x-ui.button :href="route('crm.shop_visit.proposal', $visit->public_id)" data-shop-visit-proposal>{{ __('crm::onboarding.proposal') }}</x-ui.button>
                @can('crm.visit.create')
                    <x-ui.button tone="primary" :href="route('crm.shop_visit.create', ['phone' => $visit->phone, 'shop' => $visit->shop_name])">{{ __('crm::shop_visit.again') }}</x-ui.button>
                @endcan
            </x-slot:actions>
        </x-ui.page-header>
    </x-slot:header>
    @if (request()->boolean('print'))<span hidden data-print-on-load></span>@endif
    <x-ui.errors />

    @if (session('status'))
        <div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('status') }}</div>
    @endif

    <div class="grid gap-4 lg:grid-cols-[2fr_1fr]" data-shop-visit-show="{{ $visit->public_id }}">
        <div class="grid content-start gap-4">
            <section class="{{ $box }}">
                <h2 class="mb-3 font-semibold">১ · {{ __('crm::shop_visit.s1') }}</h2>
                <dl class="{{ $dl }}">
                    <dt class="text-(--color-ink-muted)">{{ __('crm::shop_visit.shop_name') }}</dt><dd>{{ $visit->shop_name }}</dd>
                    <dt class="text-(--color-ink-muted)">{{ __('crm::shop_visit.owner_name') }}</dt><dd>{{ $dash($visit->owner_name) }}</dd>
                    <dt class="text-(--color-ink-muted)">{{ __('crm::shop_visit.phone') }}</dt><dd class="tabular-nums">{{ $dash($visit->phone) }}</dd>
                    <dt class="text-(--color-ink-muted)">{{ __('crm::shop_visit.whatsapp') }}</dt><dd class="tabular-nums">{{ $dash($visit->whatsapp) }}</dd>
                    <dt class="text-(--color-ink-muted)">{{ __('crm::shop_visit.address') }}</dt><dd>{{ $dash($visit->address) }}</dd>
                    <dt class="text-(--color-ink-muted)">{{ __('crm::shop_visit.web_page') }}</dt><dd class="break-all">{{ $dash($visit->web_page) }}</dd>
                    <dt class="text-(--color-ink-muted)">{{ __('crm::shop_visit.spoke_with') }}</dt><dd>{{ $dash($visit->spoke_with) }}</dd>
                    <dt class="text-(--color-ink-muted)">{{ __('crm::shop_visit.decides') }}</dt><dd>{{ $visit->decides ? __('crm::shop_visit.decides_'.$visit->decides) : '—' }}</dd>
                </dl>
            </section>

            <section class="{{ $box }}">
                <h2 class="mb-3 font-semibold">২–৪ · {{ __('crm::shop_visit.answers_h') }}</h2>
                @if (empty($visit->answers))
                    <p class="text-sm text-(--color-ink-muted)">—</p>
                @else
                    <dl class="{{ $dl }}">
                        @foreach ((array) $visit->answers as $a)
                            @php $v = $a['value'] ?? null; @endphp
                            <dt class="text-(--color-ink-muted)">{{ $a['q'] ?? '' }}</dt>
                            <dd>
                                @if (($a['kind'] ?? '') === 'yes_no' && in_array($v, ['yes', 'no'], true))
                                    {{ $v === 'yes' ? __('crm::shop_visit.yes') : __('crm::shop_visit.no_') }}
                                @elseif (is_array($v))
                                    {{ $v === [] ? '—' : implode(' · ', $v) }}
                                @else
                                    {{ $dash($v) }}
                                @endif
                            </dd>
                        @endforeach
                    </dl>
                @endif
                @if (filled($visit->own_words))
                    <p class="mt-3 text-sm"><span class="text-(--color-ink-muted)">{{ __('crm::shop_visit.own_words') }}:</span> {{ $visit->own_words }}</p>
                @endif
            </section>

            <section class="{{ $box }}">
                <h2 class="mb-3 font-semibold">৫ · {{ __('crm::shop_visit.s5') }}</h2>
                <dl class="{{ $dl }}">
                    <dt class="text-(--color-ink-muted)">{{ __('crm::shop_visit.package') }}</dt>
                    <dd>{{ collect((array) $visit->package)->map(fn ($p) => __('crm::shop_visit.pkg_'.$p))->implode(' · ') ?: '—' }}</dd>
                    <dt class="text-(--color-ink-muted)">{{ __('crm::shop_visit.users_count') }}</dt><dd class="tabular-nums">{{ $dash($visit->users_count) }}</dd>
                    <dt class="text-(--color-ink-muted)">{{ __('crm::shop_visit.offered_price') }}</dt><dd class="tabular-nums">{{ $visit->offered_price === null ? '—' : \App\Core\Support\Money::format($visit->offered_price, 0) }}</dd>
                    <dt class="text-(--color-ink-muted)">{{ __('crm::shop_visit.setup_fee') }}</dt><dd class="tabular-nums">{{ $visit->setup_fee === null ? '—' : \App\Core\Support\Money::format($visit->setup_fee, 0) }}</dd>
                    <dt class="text-(--color-ink-muted)">{{ __('crm::shop_visit.proposal_note') }}</dt><dd>{{ $dash($visit->proposal_note) }}</dd>
                </dl>
            </section>

            <section class="{{ $box }}">
                <h2 class="mb-3 font-semibold">৬ · {{ __('crm::shop_visit.s6') }}</h2>
                <dl class="{{ $dl }}">
                    <dt class="text-(--color-ink-muted)">{{ __('crm::shop_visit.leaflet_given') }}</dt><dd>{{ $visit->leaflet_given ? __('crm::shop_visit.yes') : __('crm::shop_visit.no_') }}</dd>
                    <dt class="text-(--color-ink-muted)">{{ __('crm::shop_visit.demo_shown') }}</dt><dd>{{ $visit->demo_shown ? __('crm::shop_visit.yes') : __('crm::shop_visit.no_') }}</dd>
                    <dt class="text-(--color-ink-muted)">{{ __('crm::shop_visit.next_step') }}</dt><dd>{{ $visit->next_step ? __('crm::shop_visit.step_'.$visit->next_step) : '—' }}</dd>
                    <dt class="text-(--color-ink-muted)">{{ __('crm::shop_visit.next_visit_at') }}</dt>
                    <dd>{{ $visit->next_visit_at?->format('d-m-Y H:i') ?? '—' }}
                        @if ($task) · <a class="text-(--color-link) underline" href="{{ route('crm.activity.index', ['kind' => 'visit']) }}">{{ $task->subject }}</a>@endif</dd>
                    <dt class="text-(--color-ink-muted)">{{ __('crm::shop_visit.best_call_time') }}</dt><dd>{{ $dash($visit->best_call_time) }}</dd>
                    <dt class="text-(--color-ink-muted)">{{ __('crm::shop_visit.objections') }}</dt><dd>{{ $dash($visit->objections) }}</dd>
                </dl>
            </section>
        </div>

        <aside class="grid content-start gap-4">
            <section class="{{ $box }}">
                <dl class="grid grid-cols-[8rem_1fr] gap-y-2 text-sm">
                    <dt class="text-(--color-ink-muted)">{{ __('crm::shop_visit.interest') }}</dt>
                    <dd>@include('crm::partials.badge', ['tone' => $tone[$visit->interest] ?? 'draft', 'text' => __('crm::shop_visit.interest_'.$visit->interest)])</dd>
                    <dt class="text-(--color-ink-muted)">{{ __('crm::shop_visit.score') }}</dt>
                    <dd class="tabular-nums">{{ $visit->score ?? '—' }}
                        @if ($scoreSays !== null && $scoreSays !== $visit->interest)
                            <span class="block text-xs text-(--color-warning)" data-score-says>{{ __('crm::shop_visit.score_says', ['interest' => __('crm::shop_visit.interest_'.$scoreSays)]) }}</span>
                        @endif
                    </dd>
                    <dt class="text-(--color-ink-muted)">{{ __('crm::shop_visit.visited_on') }}</dt><dd>{{ $visit->visited_at?->format('d-m-Y H:i') }}</dd>
                    <dt class="text-(--color-ink-muted)">{{ __('crm::shop_visit.source') }}</dt><dd>{{ __('crm::shop_visit.source_'.$visit->source) }}</dd>
                    <dt class="text-(--color-ink-muted)">{{ __('crm::shop_visit.surveyor') }}</dt><dd>{{ $visit->surveyor?->name ?? '—' }}</dd>
                    <dt class="text-(--color-ink-muted)">{{ __('crm::shop_visit.lead') }}</dt>
                    <dd>
                        @if ($visit->lead && \Illuminate\Support\Facades\Route::has('sales.lead.show') && auth()->user()?->can('sales.lead.view'))
                            <a class="text-(--color-link) underline" href="{{ route('sales.lead.show', $visit->lead_id) }}">{{ $visit->lead->document_no ?? $visit->lead->name }}</a>
                        @else
                            {{ $visit->lead?->document_no ?? '—' }}
                        @endif
                    </dd>
                    <dt class="text-(--color-ink-muted)">{{ __('crm::shop_visit.location') }}</dt>
                    <dd>
                        @if ($visit->lat !== null && $visit->lng !== null)
                            <a class="text-(--color-link) underline" target="_blank" rel="noopener noreferrer"
                               href="https://www.google.com/maps?q={{ $visit->lat }},{{ $visit->lng }}">{{ __('crm::shop_visit.map') }}</a>
                            @if ($visit->gps_accuracy_m !== null)<span class="text-(--color-ink-muted)"> ±{{ $visit->gps_accuracy_m }} m</span>@endif
                        @else
                            —
                        @endif
                    </dd>
                    @if (filled($visit->near_reason))
                        <dt class="text-(--color-ink-muted)">{{ __('crm::shop_visit.near_reason') }}</dt><dd>{{ $visit->near_reason }}</dd>
                    @endif
                </dl>
            </section>

            @if ($photos->isNotEmpty() || $paperPhotos->isNotEmpty())
                <section class="{{ $box }}">
                    <h2 class="mb-3 font-semibold">{{ __('crm::shop_visit.photos') }}</h2>
                    <div class="grid grid-cols-2 gap-2">
                        @foreach ($photos->concat($paperPhotos) as $p)
                            <a href="{{ route('crm.shop_visit.photo', [$visit->public_id, $p->id]) }}" target="_blank" rel="noopener">
                                <img src="{{ route('crm.shop_visit.photo', [$visit->public_id, $p->id]) }}" alt="{{ $p->original_name }}" loading="lazy"
                                     class="aspect-square w-full rounded-(--radius-field) border border-(--color-border) object-cover">
                            </a>
                        @endforeach
                    </div>
                </section>
            @endif
        </aside>
    </div>
</x-layouts.app>
