{{-- ⭐ প্ল্যাটফর্ম › একটা টিকিট — কথোপকথন, উত্তর/নিজের নোট, দায়িত্ব, অবস্থা --}}
@php $card = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4'; $fl = 'mt-1 h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2'; @endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $ticket->number }}</x-slot:title>
    @include('platform._nav')
    <h1 data-page-title class="mb-1 text-xl font-semibold">{{ $ticket->number }} — {{ $ticket->subject }}</h1>
    <p class="mb-4 text-sm text-(--color-ink-muted)">@if ($ticket->company)<a class="text-(--color-link) hover:underline" href="{{ route('platform.company.show', $ticket->company) }}">{{ $ticket->company->name() }}</a>@endif · {{ $ticket->opener?->name }} · {{ __('platform.ticket.categories.'.$ticket->category) }} · {{ __('platform.ticket.priorities.'.$ticket->priority) }} · {{ __('platform.ticket.statuses.'.$ticket->status) }}</p>
    <div class="grid gap-4 lg:grid-cols-3">
        <section class="{{ $card }} lg:col-span-2">@include('platform._ticket-thread')</section>
        @can('platform.open')
        <section class="{{ $card }}">
            <form method="POST" action="{{ route('platform.tickets.reply', $ticket) }}" class="space-y-2" data-platform-ticket-reply>@csrf
                <label class="block text-sm">{{ __('platform.ticket.reply') }}<textarea name="body" required rows="6" maxlength="10000" class="mt-1 w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) p-2"></textarea></label>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="internal" value="1"> {{ __('platform.ticket.internal_only') }}</label>
                <label class="block text-sm">{{ __('platform.bill.status') }}<select name="status" class="{{ $fl }}"><option value="">{{ __('platform.ticket.keep_auto') }}</option>@foreach (\App\Core\Platform\Models\PlatformTicket::STATUSES as $s)<option value="{{ $s }}">{{ __('platform.ticket.statuses.'.$s) }}</option>@endforeach</select></label>
                <label class="block text-sm">{{ __('platform.ticket.assignee') }}<select name="assigned_to" class="{{ $fl }}"><option value="">—</option>@foreach ($staff as $s)<option value="{{ $s->id }}" @selected($ticket->assigned_to === $s->id)>{{ $s->name }}</option>@endforeach</select></label>
                <x-ui.button type="submit">{{ __('platform.ticket.send') }}</x-ui.button>
            </form>
        </section>
        @endcan
    </div>
</x-layouts.app>
