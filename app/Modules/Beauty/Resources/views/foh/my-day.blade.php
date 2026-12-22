{{-- ⭐ বিউটি — কর্মীর ফোন "আমার দিন" ([[MyDayController]]); কেবল নিজের বুকিং আর নিজের টিপ; ফোনে এক কলামে, বড় বোতাম --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::foh.my_day.title') }}</x-slot:title>
    {{-- plan row 36 - "My day" installs as the staff app (manifest asked with the sign-in; worker registered by a file, no inline script) --}}
    @push('page-css')
        <link rel="manifest" href="{{ route('beauty.my_day.app.manifest') }}" crossorigin="use-credentials" data-staff-app>
    @endpush
    @push('scripts')
        <script src="{{ asset('beauty-staff-pwa.js') }}" defer @nonce></script>
    @endpush

    <x-ui.page-header :title="__('beauty::foh.my_day.title').($me ? ' · '.$me->display_name : '')" :subtitle="__('beauty::foh.my_day.hint')" />

    @if ($me === null)
        <p data-not-a-professional class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">{{ __('beauty::foh.my_day.not_linked') }}</p>
    @else
    @if (session('status')) <p class="mb-3 text-sm text-(--color-success)" role="status">{{ session('status') }}</p> @endif
    {{-- plan row 18 - her bookings in her phone calendar --}}
    <p class="mb-3 text-sm"><a href="{{ route('beauty.my_calendar') }}" class="inline-flex min-h-6 items-center underline" data-my-calendar-link>{{ __('beauty::booking.staff_calendar.link') }}</a></p>
    <p class="mb-3 text-xs text-(--color-ink-muted)" data-staff-app-hint>{{ __('beauty::pwa.staff_install_hint') }}</p>
    @error('state') <p role="alert" class="mb-3 text-sm text-(--color-danger)">{{ $message }}</p> @enderror

    @if ($next)
        {{-- ⭐ পরের গ্রাহক — আগের নোট, ফর্মুলা, অ্যালার্জির লাল দাগ (লেখা কেবল গোপন অংশের চাবিতে) --}}
        <section data-boxed data-my-next class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
            <h2 class="mb-1 text-xs uppercase text-(--color-ink-muted)">{{ __('beauty::foh.my_day.next') }}</h2>
            <p class="text-base font-semibold"><span class="tabular-nums">{{ $next['row']['at']->format('H:i') }}</span> · {{ $next['row']['customer'] ?? '—' }}</p>
            <p>{{ $next['row']['service'] }}</p>
            @if ($next['allergy'])
                <p class="mt-2 rounded-(--radius-field) border border-(--color-danger) p-2 font-semibold text-(--color-danger)" data-my-allergy role="alert">
                    <x-ui.icon name="alert-triangle" :size="14" class="inline-block align-text-bottom" /> {{ __('beauty::foh.my_day.allergy') }}@if ($next['allergy_text']): <span data-my-allergy-text>{{ $next['allergy_text'] }}</span>@else — {{ __('beauty::foh.my_day.allergy_locked') }}@endif
                </p>
            @endif
            @if ($next['notes'] !== [])
                <h3 class="mt-3 font-semibold">{{ __('beauty::foh.my_day.past_notes') }}</h3>
                <ul data-my-past-notes>
                    @foreach ($next['notes'] as $n) <li><span class="tabular-nums text-(--color-ink-muted)">{{ $n['on'] }}</span> {{ $n['note'] }}</li> @endforeach
                </ul>
            @endif
            @if ($next['formulas'] !== [])
                <h3 class="mt-3 font-semibold">{{ __('beauty::foh.my_day.formulas') }}</h3>
                <ul data-my-formulas>
                    @foreach ($next['formulas'] as $f)
                        <li><span class="tabular-nums text-(--color-ink-muted)">{{ $f['done_on'] }}</span> {{ $f['shades'] }}@if ($f['developer_percent']) · {{ $f['developer_percent'] }}%@endif @if ($f['processing_minutes']) · {{ $f['processing_minutes'] }} {{ __('beauty::foh.my_day.min') }}@endif @if ($f['note']) — {{ $f['note'] }}@endif</li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif

    <section data-boxed data-my-day class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-2 text-sm font-semibold">{{ __('beauty::foh.my_day.today') }}</h2>
        <ul class="divide-y divide-(--color-border) text-sm">
            @forelse ($rows as $r)
                <li class="py-3" data-my-booking="{{ $r['booking']?->id }}">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span><b class="tabular-nums">{{ $r['at']->format('H:i') }}</b> {{ $r['customer'] ?? '—' }} · {{ $r['service'] }}</span>
                        <x-ui.badge>{{ __('beauty::foh.today.state_is.'.$r['booking']?->state) }}</x-ui.badge>
                    </div>
                    <div class="mt-2 flex flex-wrap gap-2">
                        @if ($r['booking']?->state === 'arrived')
                            <form method="POST" action="{{ route('beauty.my_day.start', $r['booking']->id) }}">
                                @csrf <x-ui.button type="submit" tone="primary" data-my-start>{{ __('beauty::foh.today.start') }}</x-ui.button>
                            </form>
                        @endif
                        @if ($r['booking']?->state === 'in_service' && $r['mine_only'])
                            <form method="POST" action="{{ route('beauty.my_day.finish', $r['booking']->id) }}">
                                @csrf <x-ui.button type="submit" tone="primary" data-my-finish>{{ __('beauty::foh.my_day.finish') }}</x-ui.button>
                            </form>
                        @elseif ($r['booking']?->state === 'in_service')
                            <span class="text-xs text-(--color-ink-muted)">{{ __('beauty::foh.my_day.desk_finishes') }}</span>
                        @endif
                    </div>
                    @if (isset($records[$r['line_id']]))
                        @include('beauty::foh._visit-record', ['r' => $records[$r['line_id']]])
                    @endif
                </li>
            @empty
                <li class="py-2 text-(--color-ink-muted)">{{ __('beauty::foh.my_day.empty') }}</li>
            @endforelse
        </ul>
    </section>

    <section data-boxed data-my-tips class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <span>{{ __('beauty::foh.my_day.tips') }}</span> <b class="tabular-nums">৳{{ \App\Core\Support\Money::format($tips) }}</b>
    </section>

    <section data-boxed data-my-commission class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <h2 class="mb-2 font-semibold">{{ __('beauty::foh.my_day.month') }}</h2>
        <p><span>{{ __('beauty::foh.my_day.commission') }}</span> <b class="tabular-nums" data-my-commission-amount>৳{{ \App\Core\Support\Money::format($month['commission']) }}</b></p>
        <p><span>{{ __('beauty::foh.my_day.pool_tips') }}</span> <b class="tabular-nums" data-my-pool-tips>৳{{ \App\Core\Support\Money::format($month['tips']) }}</b></p>
        @if (! empty($target))
            {{-- ⭐ মাসের লক্ষ্য — কতটা হলো, কত বাকি, পেলে কত বোনাস (পরিকল্পনা §13-64) --}}
            <div data-my-target class="mt-3">
                <p><span>{{ __('beauty::foh.my_day.target') }}</span>
                    <b class="tabular-nums">৳{{ \App\Core\Support\Money::format($target['base']) }} / ৳{{ \App\Core\Support\Money::format($target['target']) }} ({{ $target['percent'] }}%)</b></p>
                <progress class="mt-1 w-full" max="100" value="{{ bccomp((string) $target['percent'], '100', 2) > 0 ? '100' : bcadd((string) $target['percent'], '0', 2) }}" aria-label="{{ __('beauty::foh.my_day.target') }}">{{ $target['percent'] }}%</progress>
                <p class="text-(--color-ink-muted)">{{ $target['met']
                    ? __('beauty::foh.my_day.target_met', ['bonus' => \App\Core\Support\Money::format($target['bonus'])])
                    : __('beauty::foh.my_day.target_left', ['left' => \App\Core\Support\Money::format($target['left']), 'bonus' => \App\Core\Support\Money::format($target['bonus'])]) }}</p>
            </div>
        @endif
    </section>
    @endif
</x-layouts.app>
