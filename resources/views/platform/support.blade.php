{{-- ⭐ কোম্পানির দিকের সাপোর্ট — নিজের টিকিট, নতুন টিকিট, উত্তর (১৫ ডিসেম্বর ২০২৬, ধাপ D) --}}
@php $card = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4'; $fl = 'mt-1 h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2'; @endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('platform.ticket.support') }}</x-slot:title>
    <h1 data-page-title class="mb-1 text-xl font-semibold">{{ __('platform.ticket.support') }}</h1>
    <p class="mb-4 text-sm text-(--color-ink-muted)">{{ __('platform.ticket.support_note') }}</p>
    @if (session('saved'))<div role="status" class="mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>@endif
    <div class="grid gap-4 lg:grid-cols-3">
        <section class="{{ $card }}" data-support-list>
            <a href="{{ route('platform.support') }}" class="mb-3 block text-sm font-semibold text-(--color-link)">+ {{ __('platform.ticket.new') }}</a>
            @forelse ($tickets as $t)
                <a href="{{ route('platform.support.show', $t) }}" @class(['block border-b border-(--color-border) py-2 text-sm hover:underline', 'font-semibold' => $ticket?->id === $t->id])>{{ $t->number }} — {{ $t->subject }}<span class="block text-xs font-normal text-(--color-ink-muted)">{{ __('platform.ticket.statuses.'.$t->status) }} · {{ $t->updated_at->diffForHumans() }}</span></a>
            @empty<p class="text-sm text-(--color-ink-muted)">{{ __('platform.dash.none') }}</p>@endforelse
        </section>
        <section class="{{ $card }} lg:col-span-2">
            @if ($ticket)
                <h2 class="mb-3 font-semibold">{{ $ticket->number }} — {{ $ticket->subject }}</h2>
                @include('platform._ticket-thread')
                <form method="POST" action="{{ route('platform.support.reply', $ticket) }}" class="mt-3 space-y-2">@csrf
                    <textarea name="body" required rows="4" maxlength="10000" aria-label="{{ __('platform.ticket.reply') }}" class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) p-2"></textarea>
                    <x-ui.button type="submit">{{ __('platform.ticket.send') }}</x-ui.button></form>
            @else
                <h2 class="mb-3 font-semibold">{{ __('platform.ticket.new') }}</h2>
                <form method="POST" action="{{ route('platform.support.store') }}" class="space-y-2" data-support-new>@csrf
                    <label class="block text-sm">{{ __('platform.ticket.subject') }}<input name="subject" required maxlength="191" value="{{ old('subject') }}" class="{{ $fl }}"></label>
                    <div class="grid gap-2 sm:grid-cols-2">
                        <label class="text-sm">{{ __('platform.ticket.category') }}<select name="category" class="{{ $fl }}">@foreach (\App\Core\Platform\Models\PlatformTicket::CATEGORIES as $c)<option value="{{ $c }}">{{ __('platform.ticket.categories.'.$c) }}</option>@endforeach</select></label>
                        <label class="text-sm">{{ __('platform.ticket.priority') }}<select name="priority" class="{{ $fl }}">@foreach (\App\Core\Platform\Models\PlatformTicket::PRIORITIES as $c)<option value="{{ $c }}" @selected($c === 'normal')>{{ __('platform.ticket.priorities.'.$c) }}</option>@endforeach</select></label>
                    </div>
                    <label class="block text-sm">{{ __('platform.ticket.body') }}<textarea name="body" required rows="6" maxlength="10000" class="mt-1 w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) p-2">{{ old('body') }}</textarea></label>
                    <x-ui.button type="submit">{{ __('platform.ticket.send') }}</x-ui.button>
                </form>
            @endif
        </section>
    </div>
</x-layouts.app>
