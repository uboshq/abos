{{-- ⭐ ১৮ ডিসেম্বর — অনলাইনে আসা মেরামতের অনুরোধ ([[BookingController::index()]]); নিন → ভরা জমার ফর্ম, না → কারণ --}}
@php
    use App\Modules\Service\Models\Booking;
    use Illuminate\Support\HtmlString;

    $columns = [
        ['key' => 'created_at', 'label' => __('service::field.requested_at'), 'width' => '7rem', 'render' => fn ($b) => $b->created_at->format('d/m H:i')],
        ['key' => 'name', 'label' => __('service::field.customer_name'), 'width' => '10rem', 'render' => fn ($b) => $b->name.' · '.$b->phone],
        ['key' => 'device', 'label' => __('service::field.model'), 'width' => '9rem', 'render' => fn ($b) => trim($b->brand.' '.$b->model)],
        ['key' => 'problem', 'label' => __('service::field.problem'), 'width' => '16rem'],
        ['key' => 'preferred_on', 'label' => __('service::field.preferred_on'), 'width' => '8rem', 'render' => fn ($b) => $b->walk_in && $b->preferred_on?->isToday() ? __('service::field.walk_in') : trim(($b->preferred_on?->format('d/m') ?? '')
            .($b->preferred_slot ? ' · '.__('service::field.slot_is.'.$b->preferred_slot) : '').($b->home_visit ? ' · '.__('service::field.home_visit') : ''))],
        ['key' => 'state', 'label' => __('service::field.status'), 'width' => '8rem', 'render' => fn ($b) => $b->job !== null
            ? new HtmlString('<a class="font-medium text-(--color-link) hover:underline" href="'.e(route('service.job.show', ['job' => $b->job->id])).'">'.e((string) $b->job->document_no).'</a>')
            : __('service::field.booking_state_is.'.$b->state).($b->decline_reason ? ' — '.$b->decline_reason : '')],
    ];
    $facetPanel = \App\Core\ListFilter\Facets::panel([\App\Core\ListFilter\Facets::one('state', __('service::field.status'), collect(Booking::STATES)->mapWithKeys(fn ($s) => [$s => __('service::field.booking_state_is.'.$s)])->all(), $state)]);
    $rowMenu = fn ($b) => \App\Modules\Service\Support\ServiceRowMenu::render(\App\Modules\Service\Support\ServiceRowMenu::build((string) $b->name, __('service::field.booking_state_is.'.$b->state), $b->job !== null ? route('service.job.show', ['job' => $b->job->id]) : null, (string) $b->phone, [
            auth()->user()?->can('handle', $b) ? ['label' => __('service::field.booking_accept'), 'icon' => 'check-circle', 'url' => route('service.booking.accept', ['booking' => $b->id]), 'method' => 'post'] : null,
        ]));
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::menu.bookings') }}</x-slot:title>
    @if (session('saved'))
        <div role="status" class="mb-3 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2.5 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
    @endif
    @if ($link)
        <p class="mb-3 text-sm">{{ __('service::field.booking_link') }}: <a class="font-medium text-(--color-link) hover:underline" href="{{ $link }}">{{ $link }}</a></p>
    @else
        <p class="mb-3 text-sm text-(--color-ink-muted)" data-booking-off>{{ __('service::field.booking_off') }}</p>
    @endif
    @if ($here)
        {{-- ⭐ ফাঁক ৫৭ — কাউন্টারে লাগানোর QR: স্ক্যান করলে এই শাখার জমার খসড়ার ফর্ম --}}
        <section data-boxed class="mb-3 flex flex-wrap items-center gap-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-3" data-self-intake>
            <div class="w-36 shrink-0">{!! $hereQr !!}</div>
            <div class="text-sm">
                <p class="font-medium">{{ __('service::field.self_intake_qr') }}</p>
                <p class="mt-1 text-(--color-ink-muted)">{{ __('service::field.self_intake_hint') }}</p>
                <a class="mt-1 inline-block break-all font-medium text-(--color-link) hover:underline" href="{{ $here }}">{{ $here }}</a>
            </div>
        </section>
    @endif
    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :facets="$facetPanel" :title="__('service::menu.bookings')" :count="(string) $bookings->total()" :columns="$columns" />
        </form>
        <x-ui.table :row-menu="$rowMenu" :empty="__('service::message.no_bookings')" :rows="$bookings" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" />
    </div>
    <x-ui.list-totals :rows="$bookings" />
    <x-ui.pager :rows="$bookings" />
    </x-ui.filter-layout>
    @foreach ($bookings as $b)
        @can('handle', $b)
            <section data-boxed class="mt-3 grid gap-2 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-3 sm:grid-cols-2">
                <p class="text-sm sm:col-span-2"><b>{{ $b->name }}</b> · {{ $b->phone }} — {{ $b->problem }}@if ($b->address) · {{ $b->address }}@endif</p>
                <form method="POST" action="{{ route('service.booking.accept', ['booking' => $b->id]) }}">
                    @csrf
                    <x-ui.button type="submit" tone="primary">{{ __('service::field.booking_accept') }}</x-ui.button>
                </form>
                <form method="POST" action="{{ route('service.booking.decline', ['booking' => $b->id]) }}" class="flex flex-wrap items-end gap-2">
                    @csrf
                    <div class="w-64"><x-ui.field name="reason" id="reason_{{ $b->id }}" :label="__('service::field.decline_reason')" required /></div>
                    <x-ui.button type="submit" tone="secondary">{{ __('service::field.booking_decline') }}</x-ui.button>
                </form>
            </section>
        @endcan
    @endforeach
</x-layouts.app>
