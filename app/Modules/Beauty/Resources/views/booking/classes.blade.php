{{-- ⭐ ক্লাস বুকিং (পরিকল্পনা §13 সারি ১০) — যোগব্যায়াম/ওয়েলনেস ক্লাস, আসন সীমিত; প্রতিটা আসন অতিথির নিজের বুকিং --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::desk.class.title') }}</x-slot:title>

    <x-ui.page-header :title="__('beauty::desk.class.title')" />
    <x-ui.errors />

    @if (session('saved'))
        <div role="status" class="mb-3 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    @can('beauty.appointment.create')
        <section data-boxed data-class-new class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-1 font-semibold">{{ __('beauty::desk.class.new') }}</h2>
            <p class="mb-3 text-xs text-(--color-ink-muted)">{{ __('beauty::desk.class.hint') }}</p>
            <form method="POST" action="{{ route('beauty.classes.store') }}" class="grid gap-3 sm:grid-cols-5">
                @csrf
                <input type="hidden" name="form_key" value="{{ $formKey }}">
                <x-ui.select name="service_id" :label="__('beauty::desk.service')" :options="$services" :selected="old('service_id')" required />
                <x-ui.select name="professional_id" :label="__('beauty::desk.class.teacher')" :options="$pros" :selected="old('professional_id')" :placeholder="__('beauty::desk.any_pro')" />
                <x-ui.field name="date" type="date" :label="__('beauty::desk.block.date')" :value="old('date', now()->toDateString())" required />
                <x-ui.field name="time" type="time" :label="__('beauty::desk.class.time')" :value="old('time')" required />
                <x-ui.field name="seats" type="number" inputmode="numeric" min="2" max="60" :label="__('beauty::desk.class.seats')" :value="old('seats', 12)" required />
                <div class="sm:col-span-5"><x-ui.button type="submit" data-class-save>{{ __('beauty::desk.class.save') }}</x-ui.button></div>
            </form>
        </section>
    @endcan

    <section data-boxed data-class-list class="mt-4 grid gap-3">
        @forelse ($classes as $c)
            <article data-class="{{ $c['model']->public_id }}" class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <header class="mb-2 flex flex-wrap items-baseline justify-between gap-2">
                    <h2 class="font-semibold">{{ $c['service'] }} <span class="text-sm font-normal text-(--color-ink-muted)">· {{ $c['pro'] }}</span></h2>
                    <p class="text-sm tabular-nums"><span>{{ $c['at']->format('d M, H:i') }}</span> · <b data-class-left>{{ __('beauty::desk.class.left', ['n' => $c['left'], 'of' => $c['model']->seats]) }}</b></p>
                </header>

                @if ($c['guests']->isNotEmpty())
                    <ul class="mb-3 divide-y divide-(--color-border) text-sm">
                        @foreach ($c['guests'] as $g)
                            <li class="flex flex-wrap items-center justify-between gap-2 py-1.5" data-class-guest="{{ $g['id'] }}">
                                <span>{{ $g['name'] }} <span class="text-(--color-ink-muted)">· {{ __('beauty::calendar.state.'.$g['state']) }}</span></span>
                                @can('beauty.appointment.cancel')
                                    <form method="POST" action="{{ route('beauty.classes.release', [$c['model']->public_id, $g['id']]) }}" class="flex items-center gap-2">
                                        @csrf
                                        <label class="sr-only" for="r-{{ $g['id'] }}">{{ __('beauty::desk.class.reason') }}</label>
                                        <input id="r-{{ $g['id'] }}" name="reason" required maxlength="120" placeholder="{{ __('beauty::desk.class.reason') }}" class="rounded-(--radius-field) border border-(--color-border) px-2 py-1 text-sm">
                                        <x-ui.button type="submit" tone="secondary">{{ __('beauty::desk.class.release') }}</x-ui.button>
                                    </form>
                                @endcan
                            </li>
                        @endforeach
                    </ul>
                @endif

                @can('beauty.appointment.create')
                    @if ($c['left'] > 0)
                        <form method="POST" action="{{ route('beauty.classes.seat', $c['model']->public_id) }}" class="grid gap-3 sm:grid-cols-4 sm:items-end" data-class-seat>
                            @csrf
                            <input type="hidden" name="form_key" value="{{ \Illuminate\Support\Str::uuid7() }}">
                            <x-ui.field name="phone" type="tel" :label="__('beauty::desk.phone')" required />
                            <x-ui.field name="name" :label="__('beauty::desk.name')" />
                            <div><x-ui.button type="submit">{{ __('beauty::desk.class.seat') }}</x-ui.button></div>
                        </form>
                    @else
                        <p class="text-sm text-(--color-ink-muted)" data-class-full>{{ __('beauty::desk.class.full') }}</p>
                    @endif
                @endcan

                @can('beauty.appointment.cancel')
                    <form method="POST" action="{{ route('beauty.classes.cancel', $c['model']->public_id) }}" class="mt-3 flex flex-wrap items-center gap-2">
                        @csrf
                        <label class="sr-only" for="c-{{ $c['model']->public_id }}">{{ __('beauty::desk.class.reason') }}</label>
                        <input id="c-{{ $c['model']->public_id }}" name="reason" required maxlength="120" placeholder="{{ __('beauty::desk.class.reason') }}" class="rounded-(--radius-field) border border-(--color-border) px-2 py-1 text-sm">
                        <x-ui.button type="submit" tone="danger" data-class-cancel>{{ __('beauty::desk.class.cancel') }}</x-ui.button>
                    </form>
                @endcan
            </article>
        @empty
            <p class="text-sm text-(--color-ink-muted)">{{ __('beauty::desk.class.none') }}</p>
        @endforelse
    </section>
</x-layouts.app>
