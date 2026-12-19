{{-- Beauty plan rows 17/73 - the guests' "1" / "2" replies for the desk ([[RepliesController]]) --}}
@php
    use Carbon\CarbonImmutable;
    use Illuminate\Support\HtmlString;

    $columns = [
        ['key' => 'at', 'label' => __('beauty::booking.two_way.col_at'), 'width' => '9rem', 'render' => fn ($r) => $r->created_at?->format('d/m H:i')],
        ['key' => 'guest', 'label' => __('beauty::booking.two_way.col_guest'), 'width' => '14rem', 'render' => fn ($r) => trim(($customers->get($r->customer_id)?->name() ?? '').' · '.$r->phone, ' ·')],
        ['key' => 'body', 'label' => __('beauty::booking.two_way.col_reply'), 'width' => '8rem', 'render' => fn ($r) => $r->body],
        ['key' => 'booking', 'label' => __('beauty::booking.two_way.col_booking'), 'width' => '12rem', 'render' => fn ($r) => $r->appointment_id && $bookings->has($r->appointment_id)
            ? CarbonImmutable::parse((string) $bookings->get($r->appointment_id)->getRawOriginal('starts_at'), 'UTC')->setTimezone(config('app.timezone'))->format('d/m H:i')
                .' · '.__('beauty::booking.state.'.$bookings->get($r->appointment_id)->state)
            : __('beauty::booking.two_way.several')],
        ['key' => 'outcome', 'label' => __('beauty::booking.two_way.col_outcome'), 'width' => '12rem', 'render' => fn ($r) => new HtmlString(
            '<span data-reply-outcome="'.e($r->outcome).'">'.e(__('beauty::booking.two_way.outcome.'.$r->outcome)).'</span>')],
        ['key' => 'act', 'label' => '', 'width' => '9rem', 'render' => fn ($r) => $r->outcome === \App\Modules\Beauty\Models\InboundReply::FOR_DESK && $r->seen_at === null
            ? new HtmlString(view('beauty::digital._reply-seen', ['r' => $r])->render()) : null],
    ];
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::menu.replies') }}</x-slot:title>
    @if (session('status')) <p class="mb-3 text-sm text-(--color-success)" role="status">{{ session('status') }}</p> @endif
    <div data-boxed data-replies-list class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <x-ui.toolbar :title="$all ? __('beauty::booking.two_way.all') : __('beauty::booking.two_way.for_desk')" :count="(string) $rows->total()" :columns="$columns">
            <x-slot:actions>
                <x-ui.button :href="route('beauty.replies.index', $all ? [] : ['show' => 'all'])">{{ $all ? __('beauty::booking.two_way.for_desk') : __('beauty::booking.two_way.all') }}</x-ui.button>
            </x-slot:actions>
        </x-ui.toolbar>
        <x-ui.table :empty="__('beauty::booking.two_way.none')" :rows="$rows" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
        <x-ui.list-totals :rows="$rows" />
        <x-ui.pager :rows="$rows" />
    </div>
</x-layouts.app>
