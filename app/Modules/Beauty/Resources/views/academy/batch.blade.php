{{-- ⭐ বিউটি একাডেমি — এক ব্যাচ ([[AcademyController::batch()]]): ছাত্র, ফি আর কিস্তি আদায়, হাজিরা, সার্টিফিকেট, ব্যাচ শুরু/শেষ --}}
@php
    $box = 'mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm';
    $field = 'w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-sm';
    $money = fn ($v) => \App\Core\Support\Money::format((string) $v);
    $active = $all->where('state', 'active');
    $netOf = fn ($e): string => bcsub((string) $e->fee, (string) $e->discount, 4);
    $dueOf = fn ($e): string => bcsub($netOf($e), (string) ($e->paid ?? '0'), 4);
    $columns = [
        ['key' => 'student', 'label' => __('beauty::academy.f.student'), 'width' => '14rem',
         'render' => fn ($e) => new \Illuminate\Support\HtmlString(e((string) $e->student?->name).' <span class="text-xs text-(--color-ink-muted)">'.e((string) $e->student?->phone).'</span>')],
        ['key' => 'net', 'label' => __('beauty::academy.f.net'), 'numeric' => true, 'width' => '8rem', 'render' => fn ($e) => $money($netOf($e))],
        ['key' => 'paid', 'label' => __('beauty::academy.f.paid'), 'numeric' => true, 'width' => '8rem', 'render' => fn ($e) => $money($e->paid ?? '0')],
        ['key' => 'due', 'label' => __('beauty::academy.f.due'), 'numeric' => true, 'width' => '8rem', 'render' => fn ($e) => $money($dueOf($e))],
        ['key' => 'attendance', 'label' => __('beauty::academy.f.attendance'), 'numeric' => true, 'width' => '6rem', 'render' => fn ($e) => (int) $e->present_days.'/'.(int) $e->days],
        ['key' => 'state', 'label' => __('beauty::academy.f.state'), 'width' => '9rem',
         'render' => fn ($e) => $e->certificate_no ? $e->certificate_no
            : view('beauty::shop-floor._badge', ['tone' => $e->state === 'dropped' ? 'draft' : 'info', 'text' => __('beauty::academy.state.'.$e->state)])],
        ['key' => 'money', 'label' => __('beauty::academy.pay'), 'width' => '20rem', 'render' => fn ($e) => view('beauty::academy._money', ['e' => $e, 'batch' => $batch, 'accounts' => $accounts])],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $batch->name }}</x-slot:title>
    <x-ui.page-header :title="$batch->name.' — '.$batch->course?->name"
        :subtitle="$batch->starts_on?->format('d/m/Y').' – '.($batch->ends_on?->format('d/m/Y') ?? '…').' · '.__('beauty::academy.state.'.$batch->state).' · '.__('beauty::academy.seats', ['n' => $all->where('state', '!=', 'dropped')->count(), 'cap' => $batch->capacity])" />

    <div class="print-hide mb-3 flex flex-wrap items-end gap-2">
        @if ($batch->state === 'open')
            <form method="POST" action="{{ route('beauty.academy.start', ['batch' => $batch->public_id]) }}">@csrf<x-ui.button type="submit" tone="secondary">{{ __('beauty::academy.start') }}</x-ui.button></form>
        @endif
        @if ($batch->state !== 'closed')
            <form method="POST" action="{{ route('beauty.academy.close', ['batch' => $batch->public_id]) }}" data-academy-close>@csrf<x-ui.button type="submit" tone="secondary">{{ __('beauty::academy.close') }}</x-ui.button></form>
        @endif
    </div>
    <x-ui.errors />

    <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('beauty::lists.noun')">
    <div data-boxed data-academy-students class="mb-4 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('beauty::academy.f.students')" :count="(string) $rows->total()" :columns="$columns" :search="false" :facets="$filters" />
        </form>
        <x-ui.table :empty="__('beauty::academy.empty')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns"
                    :row-attributes="fn ($e) => ['data-academy-enrolment' => $e->id]"
                    :row-menu="fn ($e) => view('beauty::partials.row-menu', ['items' => \App\Modules\Beauty\Support\BeautyRowMenu::enrolment($batch, $e, $dueOf($e))])" />
        <x-ui.list-totals :rows="$rows->total()" :totals="[
            ['label' => __('beauty::academy.f.net'), 'value' => $money($totals['net'])],
            ['label' => __('beauty::academy.f.paid'), 'value' => $money($totals['paid']), 'tone' => 'ok'],
            ['label' => __('beauty::academy.f.due'), 'value' => $money($totals['due']), 'tone' => 'bad'],
        ]" />
        <x-ui.pager :rows="$rows" />
    </div>
    </x-ui.filter-layout>

    @if ($batch->state !== 'closed')
        <section data-boxed data-academy-enrol class="{{ $box }}">
            <h2 class="mb-2 font-semibold">{{ __('beauty::academy.enrol') }}</h2>
            <form method="POST" action="{{ route('beauty.academy.enrol', ['batch' => $batch->public_id]) }}" class="grid gap-3 sm:grid-cols-4">
                @csrf
                <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::academy.f.student') }}</span><input name="name" required maxlength="120" value="{{ old('name') }}" class="{{ $field }}"></label>
                <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::academy.f.phone') }}</span><input name="phone" maxlength="30" inputmode="tel" value="{{ old('phone') }}" class="{{ $field }}"></label>
                <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::academy.f.discount') }}</span><input name="discount" inputmode="decimal" value="{{ old('discount') }}" class="{{ $field }}"></label>
                <div class="flex items-end"><x-ui.button type="submit" tone="primary">{{ __('beauty::academy.enrol') }}</x-ui.button></div>
            </form>
        </section>
    @endif

    @if ($active->isNotEmpty())
        <section data-boxed data-academy-attendance class="{{ $box }}">
            <h2 class="mb-2 font-semibold">{{ __('beauty::academy.attendance') }}</h2>
            <form method="POST" action="{{ route('beauty.academy.attendance', ['batch' => $batch->public_id]) }}" class="flex flex-col gap-2">
                @csrf
                <label class="flex max-w-xs flex-col gap-1"><span class="font-medium">{{ __('beauty::academy.f.date') }}</span><input type="date" name="date" required value="{{ old('date', $today) }}" class="{{ $field }}"></label>
                <div class="flex flex-wrap gap-4">
                    @foreach ($active as $e)
                        <label class="flex items-center gap-2"><input type="checkbox" name="present[]" value="{{ $e->id }}" checked> {{ $e->student?->name }}</label>
                    @endforeach
                </div>
                <div><x-ui.button type="submit" tone="secondary">{{ __('beauty::academy.mark') }}</x-ui.button></div>
            </form>
        </section>
    @endif
</x-layouts.app>
