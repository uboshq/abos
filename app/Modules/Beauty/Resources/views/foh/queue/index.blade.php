{{-- ⭐ বিউটি — রিসেপশনের ওয়াক-ইন লাইন (নমুনা B0 ট্যাব ২; [[QueueController]]) --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::foh.queue.title') }}</x-slot:title>

    <x-ui.page-header :title="__('beauty::foh.queue.title')" :subtitle="__('beauty::foh.queue.hint')"
        :more="[
            ['label' => __('beauty::foh.queue.tv'), 'url' => route('beauty.queue.screen', ['what' => 'tv'])],
            ['label' => __('beauty::foh.queue.door_qr'), 'url' => route('beauty.queue.screen', ['what' => 'join'])],
        ]" />

    @include('beauty::foh._receipt-link')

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
            <label for="queue-service-ids" class="mb-1 block text-sm font-medium">{{ __('beauty::foh.queue.service_pick') }}</label>
            <select id="queue-service-ids" name="service_ids[]" multiple size="3" aria-describedby="queue-service-ids-hint"
                    class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) p-1 text-sm">
                @foreach ($services as $id => $label)
                    <option value="{{ $id }}" @selected(in_array((string) $id, (array) old('service_ids', []), true))>{{ $label }}</option>
                @endforeach
            </select>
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

    <p class="mb-4 flex flex-wrap gap-x-6 gap-y-1 text-sm text-(--color-ink-muted)" data-queue-stats>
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

    {{-- ⓘ সারি 26: চেনা কারণ বাছলে রিপোর্টে এক দলে গোনা হয়; নিজের কথাও লেখা যায় --}}
    <datalist id="queue-leave-reasons">
        @foreach ((array) __('beauty::foh.queue.leave_reasons') as $why)
            <option value="{{ $why }}"></option>
        @endforeach
    </datalist>

    <div class="grid gap-4 lg:grid-cols-3">
        <section data-boxed data-queue-waiting class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-2 text-sm font-semibold">{{ __('beauty::foh.queue.waiting') }} <x-ui.badge>{{ $stats['waiting'] }}</x-ui.badge></h2>
            <ul class="divide-y divide-(--color-border) text-sm">
                @forelse ($waiting as $t)
                    <li class="py-2" data-queue-ticket="{{ $t->token() }}">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-mono font-semibold">{{ $t->token() }}</span>
                            <span>{{ $t->name ?: __('beauty::foh.queue.guest') }}
                                @if ($t->priority !== 'normal') <x-ui.badge tone="pending">{{ __('beauty::foh.queue.priority_is.'.$t->priority) }}</x-ui.badge> @endif
                            </span>
                            <span class="tabular-nums text-(--color-ink-muted)">{{ __('beauty::foh.queue.eta', ['n' => (int) $t->eta_min]) }}</span>
                        </div>
                        <div class="text-xs text-(--color-ink-muted)">{{ $t->servicesText() }}
                            @if ($t->requested && $t->professional_id) · {{ __('beauty::foh.queue.asked', ['name' => $pros[$t->professional_id] ?? '']) }} @endif
                        </div>
                        <div class="mt-1 flex flex-wrap items-end gap-2">
                            <form method="POST" action="{{ route('beauty.queue.call', $t->public_id) }}" class="flex items-end gap-1">
                                @csrf
                                <x-ui.field name="station" :id="'station-'.$t->id" :label="__('beauty::foh.queue.station')" :value="$t->station" />
                                <x-ui.button type="submit" tone="secondary">{{ $t->phone ? __('beauty::foh.queue.call_sms') : __('beauty::foh.queue.call') }}</x-ui.button>
                                @if ($t->professional_id === null)
                                    <x-ui.select name="professional_id" :id="'seat-pro-'.$t->id" :error-key="'seat_'.$t->id" :label="__('beauty::foh.queue.seat_with')"
                                        :placeholder="__('beauty::foh.queue.by_turn')" :options="$pros->all()" />
                                @else
                                    @error('seat_'.$t->id) <span role="alert" class="text-xs text-(--color-danger)">{{ $message }}</span> @enderror
                                @endif
                                <x-ui.button type="submit" tone="secondary" formaction="{{ route('beauty.queue.serve', $t->public_id) }}">{{ __('beauty::foh.queue.seat') }}</x-ui.button>
                            </form>
                            <form method="POST" action="{{ route('beauty.queue.leave', $t->public_id) }}" class="flex items-end gap-1">
                                @csrf
                                <x-ui.field name="reason" :id="'reason-'.$t->id" :label="__('beauty::foh.queue.leave_reason')" list="queue-leave-reasons" />
                                <x-ui.button type="submit" tone="danger">{{ __('beauty::foh.queue.leave') }}</x-ui.button>
                            </form>
                        </div>
                    </li>
                @empty
                    <li class="py-2 text-(--color-ink-muted)">{{ __('beauty::foh.queue.empty') }}</li>
                @endforelse
            </ul>
        </section>

        <section data-boxed data-queue-serving class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-2 text-sm font-semibold">{{ __('beauty::foh.queue.serving') }} <x-ui.badge>{{ $stats['serving'] }}</x-ui.badge></h2>
            <ul class="divide-y divide-(--color-border) text-sm">
                @forelse ($serving as $t)
                    <li class="flex items-center justify-between gap-2 py-2" data-queue-ticket="{{ $t->token() }}">
                        <span class="font-mono font-semibold">{{ $t->token() }}</span>
                        <span>{{ $t->servicesText() }}<span class="block text-xs text-(--color-ink-muted)">{{ $t->station }}</span></span>
                        <span class="tabular-nums text-(--color-ink-muted)">{{ __('beauty::foh.queue.running', ['n' => (int) $t->serving_at?->diffInMinutes(now(), true)]) }}</span>
                        <div class="flex gap-1">
                            @can('beauty.checkout')
                                <x-ui.button :href="route('beauty.checkout.create', $t->public_id)" data-queue-bill>{{ __('beauty::foh.checkout.open') }}</x-ui.button>
                            @endcan
                            <form method="POST" action="{{ route('beauty.queue.finish', $t->public_id) }}">
                                @csrf
                                <x-ui.button type="submit" tone="secondary">{{ __('beauty::foh.queue.finish') }}</x-ui.button>
                            </form>
                        </div>
                    </li>
                @empty
                    <li class="py-2 text-(--color-ink-muted)">{{ __('beauty::foh.queue.empty') }}</li>
                @endforelse
            </ul>
        </section>

        <section data-boxed data-queue-finished class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-2 text-sm font-semibold">{{ __('beauty::foh.queue.finished') }} <x-ui.badge>{{ $stats['done'] + $stats['left'] }}</x-ui.badge></h2>
            <ul class="divide-y divide-(--color-border) text-sm">
                @forelse ($finished as $t)
                    <li class="flex items-center justify-between gap-2 py-2" data-queue-ticket="{{ $t->token() }}">
                        <span class="font-mono font-semibold">{{ $t->token() }}</span>
                        @if ($t->state === \App\Modules\Beauty\Models\QueueTicket::LEFT)
                            <span>{{ __('beauty::foh.queue.leave') }}
                                <span class="block text-xs text-(--color-ink-muted)">{{ __('beauty::foh.queue.left_after', ['n' => (int) $t->created_at?->diffInMinutes($t->left_at, true)]) }}{{ $t->left_reason ? ' · '.$t->left_reason : '' }}</span>
                            </span>
                            <x-ui.badge tone="danger">—</x-ui.badge>
                        @else
                            <span>{{ $t->servicesText() }}</span>
                            <x-ui.badge tone="success">✓</x-ui.badge>
                        @endif
                    </li>
                @empty
                    <li class="py-2 text-(--color-ink-muted)">{{ __('beauty::foh.queue.empty') }}</li>
                @endforelse
            </ul>
            @if ($stats['left'] > 0)
                <p class="mt-2 text-xs text-(--color-ink-muted)" data-queue-lost>{{ __('beauty::foh.queue.lost_note', ['n' => $stats['left']]) }}
                    @can('beauty.report.view')
                        <a class="underline" href="{{ route('beauty.report.show', ['slug' => 'walk-ins-lost']) }}">{{ __('beauty::foh.queue.lost_report') }}</a>
                    @endcan
                </p>
            @endif
        </section>
    </div>
</x-layouts.app>
