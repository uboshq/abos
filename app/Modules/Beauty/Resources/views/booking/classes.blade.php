{{--
    ⭐ ক্লাস বুকিং (পরিকল্পনা §13 সারি 10) — যোগব্যায়াম/ওয়েলনেস ক্লাস, আসন সীমিত; প্রতিটা আসন অতিথির নিজের বুকিং।
    ⭐ পুরো মান-বার (মালিকের আদেশ, 19 ডিসেম্বর 2026) — আগে কার্ডের সারি; এখন ছাঁকনি ([[ClassListFilters]]), খোঁজা-বার, কলাম, সারির ⋮।
      ⓘ আসন দেওয়া/ছাড়া আর বাতিলে ফোন বা কারণ লিখতে হয় — তাই ⋮ "এই ক্লাসের কাজ" অংশ খোলে (`?pick=`), ফর্মগুলো সেখানে।
--}}
@php
    use App\Modules\Beauty\Support\Lists\BeautyRowMenus;
    use App\Modules\Beauty\Support\Lists\ClassListFilters;
    use Illuminate\Support\HtmlString;

    $user = auth()->user();
    $info = fn ($m) => $classes[$m->public_id] ?? null;
    $columns = [
        ['key' => 'service', 'label' => __('beauty::desk.service'), 'width' => '12rem', 'render' => fn ($m) => new HtmlString('<span data-class="'.e($m->public_id).'">'.e($info($m)['service'] ?? '').'</span>')],
        ['key' => 'teacher', 'label' => __('beauty::desk.class.teacher'), 'width' => '10rem', 'render' => fn ($m) => $info($m)['pro'] ?? ''],
        ['key' => 'at', 'label' => __('beauty::desk.class.time'), 'width' => '9rem', 'render' => fn ($m) => $info($m)['at']->format('d/m/Y H:i')],
        ['key' => 'seats', 'label' => __('beauty::desk.class.seats'), 'width' => '10rem', 'render' => fn ($m) => $m->state === 'cancelled' ? __('beauty::list.when.cancelled')
            : new HtmlString('<b data-class-left>'.e(__('beauty::desk.class.left', ['n' => $info($m)['left'], 'of' => $m->seats])).'</b>')],
        ['key' => 'guests', 'label' => __('beauty::list.f.guests'), 'width' => '16rem', 'wrap' => true,
         'render' => fn ($m) => $info($m)['guests']->map(fn ($g) => $g['name'])->implode(', ') ?: '—'],
    ];
    // ⭐ সারির ⋮ — আসন দিন / আসন ছাড়ুন / ক্লাস বাতিল: নিচের কাজের অংশে এই ক্লাস বেছে খোলে
    $rowMenu = function ($m) use ($info, $user) {
        $c = $info($m);
        $open = $m->state === 'open' && ! $c['at']->isPast();
        $pick = fn () => request()->fullUrlWithQuery(['pick' => $m->public_id]).'#class-work';
        $closed = $m->state === 'cancelled' ? __('beauty::list.when.cancelled') : __('beauty::list.when.past');

        return view('beauty::partials.row-menu', ['items' => BeautyRowMenus::build(
            $c['service'].' · '.$c['at']->format('d/m H:i'), $open ? __('beauty::list.when.coming') : $closed, null, null, [
                ['label' => __('beauty::desk.class.seat'), 'icon' => 'plus', 'url' => $pick(),
                 'off' => ! $user?->can('beauty.appointment.create') ? __('core.row_menu.why_no_key') : (! $open ? $closed : ($c['left'] < 1 ? __('beauty::desk.class.full') : null))],
                ['label' => __('beauty::desk.class.release'), 'icon' => 'undo', 'url' => $pick(),
                 'off' => ! $user?->can('beauty.appointment.cancel') ? __('core.row_menu.why_no_key') : (! $open ? $closed : ($c['guests']->isEmpty() ? __('beauty::list.why.no_seat') : null))],
                ['label' => __('beauty::desk.class.cancel'), 'icon' => 'cancel', 'tone' => 'danger', 'url' => $pick(),
                 'off' => ! $user?->can('beauty.appointment.cancel') ? __('core.row_menu.why_no_key') : (! $open ? $closed : null)],
            ])]);
    };
    $work = $picked !== null ? ($classes[$picked] ?? null) : null;
    $c = $work;
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::desk.class.title') }}</x-slot:title>

    <x-ui.page-header :title="__('beauty::desk.class.title')" />
    <x-ui.errors />

    @if (session('saved'))
        <div role="status" class="mb-3 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif

    @can('beauty.appointment.create')
        <section id="class-new" data-boxed data-class-new class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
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

    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::desk.class.title')">
    <div data-boxed data-class-list class="mt-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('beauty::desk.class.title')" :count="(string) $rows->total()" :columns="$columns" :search="false"
                :sort="\App\Core\ListFilter\ListSort::labels(array_keys(ClassListFilters::SORTS))"
                :facets="$filters" view>
                <x-slot:actions>
                    @can('beauty.appointment.create')
                        <x-ui.button tone="primary" icon="plus" href="#class-new">{{ __('beauty::desk.class.new') }}</x-ui.button>
                    @endcan
                </x-slot:actions>
            </x-ui.toolbar>
        </form>
        <x-ui.table :empty="__('beauty::desk.class.none')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" :row-menu="$rowMenu" />
        <x-ui.list-totals :rows="$rows" :columns="$columns" />
        <x-ui.pager :rows="$rows" />
    </div>
    </x-ui.filter-layout>

    {{-- ⓘ ⋮ থেকে বাছা ক্লাসের কাজ — আসন দিন (ফোন), প্রতি অতিথির আসন ছাড়ুন (কারণ), পুরো ক্লাস বাতিল (কারণ) --}}
    @if ($work !== null)
        <section id="class-work" data-boxed data-class-work="{{ $c['model']->public_id }}" class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <header class="mb-2 flex flex-wrap items-baseline justify-between gap-2">
                <h2 class="font-semibold">{{ $c['service'] }} <span class="text-sm font-normal text-(--color-ink-muted)">· {{ $c['pro'] }}</span></h2>
                <p class="text-sm tabular-nums"><span>{{ $c['at']->format('d/m/Y H:i') }}</span> · <b>{{ __('beauty::desk.class.left', ['n' => $c['left'], 'of' => $c['model']->seats]) }}</b></p>
            </header>

            @if ($c['model']->state !== 'open' || $c['at']->isPast())
                <p class="text-sm text-(--color-ink-muted)">{{ $c['model']->state === 'cancelled' ? __('beauty::list.when.cancelled') : __('beauty::list.when.past') }}</p>
            @else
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
            @endif
        </section>
    @endif
</x-layouts.app>
