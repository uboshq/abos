{{-- ⭐ প্ল্যাটফর্ম › সাপোর্ট টিকিট (১৫ ডিসেম্বর ২০২৬, ধাপ D) --}}
@php
    $card = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $fl = 'h-(--spacing-field) rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3';
    $th = 'border-b border-(--color-border) px-3 py-2 text-left text-xs font-semibold text-(--color-ink-muted)';
    $td = 'border-b border-(--color-border) px-3 py-2 text-sm';
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('platform.ticket.title') }}</x-slot:title>
    @include('platform._nav')
    <div class="mb-4 flex items-center gap-3"><h1 data-page-title class="text-xl font-semibold">{{ __('platform.ticket.title') }}</h1><span class="rounded-full bg-(--color-danger) px-2 text-xs text-white">{{ $openCount }}</span></div>
    <section class="{{ $card }}" data-platform-tickets>
        <form method="GET" class="mb-3 flex gap-2"><select name="status" aria-label="{{ __('platform.bill.status') }}" class="{{ $fl }}"><option value="">{{ __('platform.bill.all') }}</option>@foreach (\App\Core\Platform\Models\PlatformTicket::STATUSES as $s)<option value="{{ $s }}" @selected(request('status') === $s)>{{ __('platform.ticket.statuses.'.$s) }}</option>@endforeach</select><x-ui.button tone="secondary" type="submit">{{ __('platform.activity.filter') }}</x-ui.button></form>
        @if ($tickets->isEmpty())<p class="text-sm text-(--color-ink-muted)">{{ __('platform.dash.none') }}</p>@else
        <div class="overflow-x-auto"><table class="ui-grid w-full"><thead><tr><th class="{{ $th }}">{{ __('platform.ticket.no') }}</th><th class="{{ $th }}">{{ __('platform.col_company') }}</th><th class="{{ $th }}">{{ __('platform.ticket.subject') }}</th><th class="{{ $th }}">{{ __('platform.ticket.priority') }}</th><th class="{{ $th }}">{{ __('platform.bill.status') }}</th><th class="{{ $th }}">{{ __('platform.ticket.assignee') }}</th><th class="{{ $th }}">{{ __('platform.ticket.first_reply') }}</th></tr></thead><tbody>
        @foreach ($tickets as $t)
            <tr><td class="{{ $td }}"><a class="font-medium text-(--color-link) hover:underline" href="{{ route('platform.tickets.show', $t) }}">{{ $t->number }}</a></td><td class="{{ $td }}">{{ $t->company?->name() }}</td><td class="{{ $td }}">{{ $t->subject }}<span class="block text-xs text-(--color-ink-muted)">{{ __('platform.ticket.categories.'.$t->category) }} · {{ $t->created_at->diffForHumans() }}</span></td>
                <td @class([$td, 'font-semibold text-(--color-danger)' => in_array($t->priority, ['urgent', 'high'], true)])>{{ __('platform.ticket.priorities.'.$t->priority) }}</td><td class="{{ $td }}">{{ __('platform.ticket.statuses.'.$t->status) }}</td><td class="{{ $td }}">{{ $t->assignee?->name ?? '—' }}</td>
                @php $slaH = (int) ($slaHours[$t->company_id] ?? 24); $missed = $t->first_reply_at ? $t->first_reply_at->gt($t->created_at->copy()->addHours($slaH)) : ($t->status !== 'closed' && now()->gt($t->created_at->copy()->addHours($slaH))); @endphp
                <td @class([$td, 'text-xs', 'font-semibold text-(--color-danger)' => $missed])>{{ $t->first_reply_at ? $t->created_at->diffForHumans($t->first_reply_at, true) : '—' }}@if ($missed)<span class="block">{{ __('platform.sla.breach') }} ({{ $slaH }}h)</span>@endif</td></tr>
        @endforeach
        </tbody></table></div><x-ui.pager :rows="$tickets" />@endif
    </section>
</x-layouts.app>
