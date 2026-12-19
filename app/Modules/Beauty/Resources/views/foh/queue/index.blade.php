{{--
    ⭐ বিউটি — রিসেপশনের ওয়াক-ইন লাইন (নমুনা B0 ট্যাব 2; [[QueueController]])।
    ⭐ পুরো মান-বার (মালিকের আদেশ, 19 ডিসেম্বর 2026) — আগে তিন খোপের <ul> আর সারির ভেতরে ফর্ম; এখন আজকের এক তালিকা ([[QueueListFilters]])
      আর সারির ⋮: ডাকুন, পালা ধরে বা বাছা কর্মীর কাছে বসান, চলে গেছেন (চেনা কারণ ধরে — রিপোর্টে এক দলে গোনা হয়), বিল, শেষ।
--}}
@php
    use App\Modules\Beauty\Models\QueueTicket;
    use App\Modules\Beauty\Support\Lists\BeautyRowMenus;
    use App\Modules\Beauty\Support\Lists\QueueListFilters;
    use Illuminate\Support\HtmlString;

    $user = auth()->user();
    $free = collect($turns)->reject(fn ($r) => $r['busy'])->pluck('professional_id')->all();
    $columns = [
        ['key' => 'token', 'label' => __('beauty::list.f.token'), 'width' => '6rem', 'render' => fn ($t) => new HtmlString('<span class="font-mono font-semibold" data-queue-ticket="'.e($t->token()).'">'.e($t->token()).'</span>')],
        ['key' => 'name', 'label' => __('beauty::foh.queue.name'), 'width' => '10rem', 'render' => fn ($t) => ($t->name ?: __('beauty::foh.queue.guest'))
            .($t->priority !== 'normal' ? ' · '.__('beauty::foh.queue.priority_is.'.$t->priority) : '')],
        ['key' => 'services', 'label' => __('beauty::foh.queue.services'), 'width' => '14rem', 'wrap' => true, 'render' => fn ($t) => $t->servicesText()
            .($t->requested && $t->professional_id ? ' · '.__('beauty::foh.queue.asked', ['name' => $pros[$t->professional_id] ?? '']) : '')],
        ['key' => 'state', 'label' => __('beauty::list.filter.state'), 'width' => '14rem', 'wrap' => true, 'render' => fn ($t) => match (QueueListFilters::stateOf($t)) {
            'waiting' => __('beauty::list.queue.waiting').' · '.__('beauty::foh.queue.eta', ['n' => (int) $t->eta_min]),
            'serving' => __('beauty::list.queue.serving').' · '.__('beauty::foh.queue.running', ['n' => (int) $t->serving_at?->diffInMinutes(now(), true)]).($t->station ? ' · '.$t->station : ''),
            'left' => __('beauty::list.queue.left').' · '.__('beauty::foh.queue.left_after', ['n' => (int) $t->created_at?->diffInMinutes($t->left_at, true)]).($t->left_reason ? ' · '.$t->left_reason : ''),
            default => __('beauty::list.queue.done'),
        }],
    ];
    $rowMenu = function ($t) use ($user, $pros, $free) {
        $state = QueueListFilters::stateOf($t);
        $canQueue = (bool) $user?->can('beauty.queue.manage');
        $work = [];
        if ($state === 'waiting') {
            $work[] = ['label' => $t->phone ? __('beauty::foh.queue.call_sms') : __('beauty::foh.queue.call'), 'icon' => 'megaphone', 'method' => 'post',
                'url' => route('beauty.queue.call', $t->public_id), 'fields' => ['station' => (string) $t->station], 'off' => $canQueue ? null : __('core.row_menu.why_no_key')];
            $work[] = ['label' => $t->professional_id ? __('beauty::foh.queue.seat') : __('beauty::list.action.seat_by_turn'), 'icon' => 'play', 'method' => 'post',
                'url' => route('beauty.queue.serve', $t->public_id), 'fields' => ['station' => (string) $t->station], 'off' => $canQueue ? null : __('core.row_menu.why_no_key')];
            if ($t->professional_id === null) {
                foreach ($free as $proId) {
                    $work[] = ['label' => __('beauty::list.action.seat_with', ['name' => $pros[$proId] ?? '']), 'icon' => 'person', 'method' => 'post',
                        'url' => route('beauty.queue.serve', $t->public_id), 'fields' => ['station' => (string) $t->station, 'professional_id' => $proId],
                        'off' => $canQueue ? null : __('core.row_menu.why_no_key')];
                }
            }
            foreach ((array) __('beauty::foh.queue.leave_reasons') as $why) {
                $work[] = ['label' => __('beauty::list.action.left_because', ['why' => $why]), 'icon' => 'cancel', 'tone' => 'danger', 'method' => 'post',
                    'url' => route('beauty.queue.leave', $t->public_id), 'fields' => ['reason' => (string) $why], 'off' => $canQueue ? null : __('core.row_menu.why_no_key')];
            }
        } elseif ($state === 'serving') {
            $work[] = ['label' => __('beauty::foh.checkout.open'), 'icon' => 'receipt', 'url' => route('beauty.checkout.create', $t->public_id),
                'off' => $user?->can('beauty.checkout') ? null : __('core.row_menu.why_no_key')];
            $work[] = ['label' => __('beauty::foh.queue.finish'), 'icon' => 'check-circle', 'method' => 'post', 'url' => route('beauty.queue.finish', $t->public_id),
                'off' => $canQueue ? null : __('core.row_menu.why_no_key')];
        } else {
            $work[] = ['label' => __('beauty::foh.queue.finish'), 'icon' => 'check-circle', 'off' => __('beauty::list.why.queue_closed')];
        }

        return view('beauty::partials.row-menu', ['items' => BeautyRowMenus::build($t->token().' · '.($t->name ?: __('beauty::foh.queue.guest')), __('beauty::list.queue.'.$state), null, null, $work)]);
    };
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::foh.queue.title') }}</x-slot:title>

    <x-ui.page-header :title="__('beauty::foh.queue.title')" :subtitle="__('beauty::foh.queue.hint')"
        :more="[
            ['label' => __('beauty::foh.queue.tv'), 'url' => route('beauty.queue.screen', ['what' => 'tv'])],
            ['label' => __('beauty::foh.queue.door_qr'), 'url' => route('beauty.queue.screen', ['what' => 'join'])],
        ]" />

    @include('beauty::foh._receipt-link')
    <x-ui.errors />

    {{-- ⓘ শাখার চেক-ইন ট্যাবলেট — নতুন চাবি দিলে পুরোনো ট্যাবলেট আর খোলে না ([[KioskController::key()]]) --}}
    <form method="POST" action="{{ route('beauty.kiosk.key') }}" data-kiosk-key class="mb-3 flex flex-wrap items-center gap-2 text-sm">
        @csrf
        <x-ui.button type="submit" icon="grid">{{ __('beauty::foh.kiosk.open_tablet') }}</x-ui.button>
        <span class="text-(--color-ink-muted)">{{ __('beauty::foh.kiosk.open_tablet_note') }}</span>
        @error('kiosk') <span role="alert" class="text-(--color-danger)">{{ $message }}</span> @enderror
    </form>

    <form method="POST" action="{{ route('beauty.queue.store') }}" data-queue-issue
          class="mb-4 grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-4">
        @csrf
        <x-ui.field name="name" :label="__('beauty::foh.queue.name')" />
        <x-ui.field name="phone" :label="__('beauty::foh.queue.phone')" inputmode="tel" />
        <x-ui.field name="services" :label="__('beauty::foh.queue.services')" :hint="__('beauty::foh.queue.services_hint')" />
        {{-- ⭐ সারি 25: তালিকার সেবা বাছলে পালা কেবল দক্ষ কর্মীকে দেয়; কর্মী বাছলে সেটা গ্রাহকের চাওয়া, পালায় গোনা হয় না --}}
        <div data-queue-pick-services>
            {{-- ⓘ কয়েকটা সেবা — টিক দেওয়ার তালিকা (x-ui.select একটাই বাছে; Tab2-এর ফর্ম-পাহারা, 19 Dec 2026) --}}
            <fieldset aria-describedby="queue-service-ids-hint">
                <legend class="mb-1 block text-sm font-medium">{{ __('beauty::foh.queue.service_pick') }}</legend>
                <div class="grid max-h-40 gap-1 overflow-y-auto rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) p-2 text-sm sm:grid-cols-2">
                    @foreach ($services as $id => $label)
                        <label class="flex items-center gap-2">
                            <input type="checkbox" name="service_ids[]" value="{{ $id }}" @checked(in_array((string) $id, array_map('strval', (array) old('service_ids', [])), true))>
                            <span>{{ $label }}</span>
                        </label>
                    @endforeach
                </div>
            </fieldset>
            <p id="queue-service-ids-hint" class="mt-1 text-xs text-(--color-ink-muted)">{{ __('beauty::foh.queue.service_pick_hint') }}</p>
            @error('service_ids') <p role="alert" class="mt-1 text-xs text-(--color-danger)">{{ $message }}</p> @enderror
            @error('service_ids.*') <p role="alert" class="mt-1 text-xs text-(--color-danger)">{{ $message }}</p> @enderror
        </div>
        <x-ui.select name="professional_id" id="queue-asked-pro" :label="__('beauty::foh.queue.asked_for')" :hint="__('beauty::foh.queue.asked_for_hint')"
            :placeholder="__('beauty::foh.queue.by_turn')" :options="$pros->all()" />
        <x-ui.select name="priority" :label="__('beauty::foh.queue.priority')" selected="normal"
            :options="collect(\App\Modules\Beauty\Models\QueueTicket::PRIORITIES)->mapWithKeys(fn ($p) => [$p => __('beauty::foh.queue.priority_is.'.$p)])->all()" />
        <div class="flex items-end"><x-ui.button type="submit">{{ __('beauty::foh.queue.issue') }}</x-ui.button></div>
    </form>

    {{-- ⓘ `data-figures` — চলতি সংখ্যার লাইন, পাতার ব্যাখ্যা নয়: ABOS রূপের মাথার স্ক্রিপ্ট ([[abos-list-head.js]]) এটাকে ⓘ-তে লুকাত (মালিক, ২০ ডিসেম্বর ২০২৬) --}}
    <p class="mb-4 flex flex-wrap gap-x-6 gap-y-1 text-sm text-(--color-ink-muted)" data-queue-stats data-figures>
        <span>{{ __('beauty::foh.queue.from_away', ['n' => $fromAway]) }}</span>
        @if ($stats['avg_wait'] !== null)
            <span>{{ __('beauty::foh.queue.avg_wait', ['n' => $stats['avg_wait']]) }}</span>
        @endif
    </p>

    {{-- ⭐ পালার বোর্ড (সারি 25) — কাজে থাকা কর্মীরা পালার ক্রমে; প্রথম খালি জনই পরের ওয়াক-ইন পান --}}
    <section data-boxed data-queue-turns class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-1 text-sm font-semibold">{{ __('beauty::foh.queue.turns_title') }}</h2>
        <p class="mb-2 text-xs text-(--color-ink-muted)">{{ __('beauty::foh.queue.turns_hint') }}</p>
        <ol class="divide-y divide-(--color-border) text-sm">
            @forelse ($turns as $i => $row)
                <li class="flex flex-wrap items-center justify-between gap-2 py-1.5" data-queue-turn="{{ $row['professional_id'] }}">
                    <span><span class="tabular-nums text-(--color-ink-muted)">{{ $i + 1 }}.</span> {{ $pros[$row['professional_id']] ?? '—' }}</span>
                    <span class="flex flex-wrap items-center gap-2 text-xs">
                        <span class="tabular-nums">{{ __('beauty::foh.queue.turns_done', ['n' => $row['turns']]) }}</span>
                        @if ($row['requests'] > 0) <span class="tabular-nums text-(--color-ink-muted)">{{ __('beauty::foh.queue.turns_asked', ['n' => $row['requests']]) }}</span> @endif
                        @if ($row['busy'])
                            <x-ui.badge tone="pending">{{ __('beauty::foh.queue.turn_busy') }}</x-ui.badge>
                        @elseif ($row['booked_soon'])
                            <x-ui.badge tone="pending">{{ __('beauty::foh.queue.turn_booked') }}</x-ui.badge>
                        @else
                            <x-ui.badge tone="success">{{ __('beauty::foh.queue.turn_free') }}</x-ui.badge>
                        @endif
                    </span>
                </li>
            @empty
                <li class="py-1.5 text-(--color-ink-muted)">{{ __('beauty::foh.queue.turns_none') }}</li>
            @endforelse
        </ol>
    </section>

    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::foh.queue.title')">
    <div data-boxed data-queue-waiting class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('beauty::list.queue.today')" :count="(string) $rows->total()" :columns="$columns"
                :search-placeholder="__('beauty::list.search.queue')" :facets="$filters" view />
        </form>
        <x-ui.table :empty="$q !== '' ? __('core.empty.no_results') : __('beauty::foh.queue.empty')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" :row-menu="$rowMenu" />
        <x-ui.list-totals :rows="$rows" :columns="$columns" :totals="[
            ['label' => __('beauty::foh.queue.waiting'), 'value' => (string) $stats['waiting']],
            ['label' => __('beauty::foh.queue.serving'), 'value' => (string) $stats['serving'], 'tone' => 'ok'],
            ['label' => __('beauty::foh.queue.finished'), 'value' => (string) ($stats['done'] + $stats['left'])],
        ]" />
        <x-ui.pager :rows="$rows" />
        @if ($stats['left'] > 0)
            <p class="px-4 pb-3 text-xs text-(--color-ink-muted)" data-queue-lost>{{ __('beauty::foh.queue.lost_note', ['n' => $stats['left']]) }}
                @can('beauty.report.view')
                    <a class="underline" href="{{ route('beauty.report.show', ['slug' => 'walk-ins-lost']) }}">{{ __('beauty::foh.queue.lost_report') }}</a>
                @endcan
            </p>
        @endif
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
