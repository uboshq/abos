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
          class="mb-4 grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 sm:grid-cols-5">
        @csrf
        <x-ui.field name="name" :label="__('beauty::foh.queue.name')" />
        <x-ui.field name="phone" :label="__('beauty::foh.queue.phone')" inputmode="tel" />
        <x-ui.field name="services" :label="__('beauty::foh.queue.services')" :hint="__('beauty::foh.queue.services_hint')" />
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
                        <div class="text-xs text-(--color-ink-muted)">{{ $t->servicesText() }}</div>
                        <div class="mt-1 flex flex-wrap items-end gap-2">
                            <form method="POST" action="{{ route('beauty.queue.call', $t->public_id) }}" class="flex items-end gap-1">
                                @csrf
                                <x-ui.field name="station" :id="'station-'.$t->id" :label="__('beauty::foh.queue.station')" :value="$t->station" />
                                <x-ui.button type="submit" tone="secondary">{{ $t->phone ? __('beauty::foh.queue.call_sms') : __('beauty::foh.queue.call') }}</x-ui.button>
                                <x-ui.button type="submit" tone="secondary" formaction="{{ route('beauty.queue.serve', $t->public_id) }}">{{ __('beauty::foh.queue.seat') }}</x-ui.button>
                            </form>
                            <form method="POST" action="{{ route('beauty.queue.leave', $t->public_id) }}" class="flex items-end gap-1">
                                @csrf
                                <x-ui.field name="reason" :id="'reason-'.$t->id" :label="__('beauty::foh.queue.leave_reason')" />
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
                <p class="mt-2 text-xs text-(--color-ink-muted)" data-queue-lost>{{ __('beauty::foh.queue.lost_note', ['n' => $stats['left']]) }}</p>
            @endif
        </section>
    </div>
</x-layouts.app>
