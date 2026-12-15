{{-- ⭐ প্ল্যাটফর্ম › দুইজনের সই — অপেক্ষার বড় কাজ; যিনি চেয়েছেন তিনি নিজে মঞ্জুর করতে পারেন না (১৬ ডিসেম্বর ২০২৬) --}}
@php
    $card = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $th = 'border-b border-(--color-border) px-3 py-2 text-left text-xs font-semibold text-(--color-ink-muted)';
    $td = 'border-b border-(--color-border) px-3 py-2 text-sm align-top';
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('platform.two.title') }}</x-slot:title>
    @include('platform._nav')
    @if ($errors->any())<div class="mb-4 rounded-(--radius-card) border border-(--color-danger) p-3 text-sm text-(--color-danger)" role="alert">@foreach ($errors->all() as $err)<p>{{ $err }}</p>@endforeach</div>@endif
    @php
        $canLife = auth()->user()->can('platform.lifecycle');
        $twoColumns = [
            ['key' => 'id', 'label' => '#', 'width' => '4rem', 'render' => fn ($r) => $r->id],
            ['key' => 'kind', 'label' => __('platform.two.kind'), 'width' => '10rem', 'render' => fn ($r) => new \Illuminate\Support\HtmlString('<span class="font-semibold text-(--color-danger)">'.e(__('platform.two.kinds.'.$r->kind)).'</span>')],
            ['key' => 'company', 'label' => __('platform.col_company'), 'render' => fn ($r) => $r->company_name ?? '—'],
            ['key' => 'asked', 'label' => __('platform.two.asked'), 'width' => '11rem', 'render' => fn ($r) => $r->asker.' · '.\Illuminate\Support\Carbon::parse($r->created_at)->translatedFormat('j M, g:i A')],
            ['key' => 'reason', 'label' => __('platform.reason'), 'wrap' => true, 'render' => fn ($r) => $r->reason],
            ['key' => 'status', 'label' => __('platform.bill.status'), 'width' => '22rem', 'wrap' => true, 'render' => fn ($r) => $r->status === 'waiting'
                ? ($canLife ? new \Illuminate\Support\HtmlString(view('platform.cells.approvals-1', ['r' => $r])->render()) : __('platform.two.statuses.waiting'))
                : new \Illuminate\Support\HtmlString(e(__('platform.two.statuses.'.$r->status).' — '.$r->decider).'<span class="block text-xs text-(--color-ink-muted)">'.e($r->decision_note).'</span>')],
        ];
    @endphp
    @include('platform._listpage', ['barTitle' => __('platform.two.title'), 'columns' => $twoColumns, 'rows' => $rows, 'sortKeys' => ['newest', 'oldest'],
        'badge' => '<span class="text-xs text-(--color-ink-muted) whitespace-nowrap">'.e(\App\Core\Platform\TwoPerson::on() ? __('platform.two.note_on') : __('platform.two.note_off')).'</span>'])
    @include('platform._audit', ['actions' => ['two_person']])
</x-layouts.app>
