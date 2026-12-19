{{-- ⭐ কোম্পানির "সংযোগ" — API চাবি, webhook, SCIM, সাপোর্টের দেখার অনুমতি (১৬ ডিসেম্বর ২০২৬); কেবল সুপার অ্যাডমিন --}}
@php
    $card = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $fl = 'h-(--spacing-field) rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 text-sm';
    $ok = 'mb-4 rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)';
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('platform.int.title') }}</x-slot:title>
    <h1 data-page-title class="mb-1 text-xl font-semibold">{{ __('platform.int.title') }}</h1>
    <p class="mb-4 text-sm text-(--color-ink-muted)">{{ __('platform.int.note') }}</p>

    @if (session('status'))<div role="status" class="{{ $ok }}">{{ session('status') }}</div>@endif
    @if ($plain)
        <div role="status" class="{{ $ok }}" data-plain-key>{{ __('platform.int.copy_once') }}<code class="mt-1 block font-mono text-base select-all break-all">{{ $plain }}</code></div>
    @endif
    @if ($secret)
        <div role="status" class="{{ $ok }}" data-hook-secret>{{ __('platform.int.secret_once') }}<code class="mt-1 block font-mono text-base select-all break-all">{{ $secret }}</code></div>
    @endif

    <div class="grid gap-4 lg:grid-cols-2">
        <section class="{{ $card }}" data-int-keys>
            <h2 class="mb-2 font-semibold">{{ __('platform.int.keys') }}</h2>
            <table class="ui-list w-full text-sm">
                <thead><tr class="border-b border-(--color-border) text-start text-xs text-(--color-ink-muted)">
                    <th class="text-start">{{ __('platform.int.name') }}</th><th class="text-start">{{ __('platform.int.scopes') }}</th><th class="text-start">{{ __('platform.int.last_used') }}</th><th></th></tr></thead>
                <tbody>
                @forelse ($keys as $k)
                    <tr class="border-b border-(--color-border)">
                        <td>{{ $k->name }} <span class="font-mono text-xs text-(--color-ink-muted)">{{ $k->prefix }}…</span></td>
                        <td>{{ collect($k->scopes)->map(fn ($s) => __('platform.int.scope_'.$s))->join(', ') }}</td>
                        <td class="text-xs">{{ $k->revoked_at ? __('platform.int.revoked_at', ['t' => $k->revoked_at->format('d M Y')]) : ($k->last_used_at?->diffForHumans() ?? '—') }}</td>
                        <td class="text-end">@unless ($k->revoked_at)
                            <form method="POST" action="{{ route('platform.int.keys.revoke', $k) }}">@csrf<button type="submit" class="text-xs text-(--color-danger) hover:underline">{{ __('platform.int.revoke') }}</button></form>
                        @endunless</td>
                    </tr>
                @empty<tr><td colspan="4" class="text-(--color-ink-muted)">{{ __('platform.dash.none') }}</td></tr>@endforelse
                </tbody>
            </table>
            <form method="POST" action="{{ route('platform.int.keys.store') }}" class="mt-3 flex flex-wrap items-center gap-2">@csrf
                <input name="name" required maxlength="120" placeholder="{{ __('platform.int.name') }}" aria-label="{{ __('platform.int.name') }}" class="{{ $fl }} min-w-0 flex-1">
                @foreach (\App\Core\Platform\Models\CompanyApiKey::SCOPES as $s)
                    <label class="flex items-center gap-1 text-sm"><input type="checkbox" name="scopes[]" value="{{ $s }}" @checked($s === 'read')>{{ __('platform.int.scope_'.$s) }}</label>
                @endforeach
                <x-ui.button type="submit">{{ __('platform.int.new_key') }}</x-ui.button>
            </form>
            <p class="mt-3 text-xs text-(--color-ink-muted)">{{ __('platform.int.how_api') }}
                <code class="block font-mono">GET {{ url('/api/open/v1/customers') }}</code>
                <code class="block font-mono">GET {{ url('/api/commerce/v1/orders') }}</code>
                <code class="block font-mono">SCIM: {{ url('/api/scim/v2') }}</code></p>
        </section>

        <section class="{{ $card }}" data-int-hooks>
            <h2 class="mb-2 font-semibold">{{ __('platform.int.hooks') }}</h2>
            @forelse ($hooks as $h)
                <div class="flex items-center justify-between gap-2 border-b border-(--color-border) py-1 text-sm">
                    <span class="min-w-0"><span class="block truncate font-mono text-xs">{{ $h->url }}</span>
                        <span class="text-xs text-(--color-ink-muted)">{{ implode(', ', $h->events) }} · {{ $h->is_active ? __('platform.int.on') : __('platform.int.off') }}@if ($h->last_status) · HTTP {{ $h->last_status }}@endif @if ($h->fails) · {{ __('platform.int.fails', ['n' => $h->fails]) }}@endif</span></span>
                    <span class="flex shrink-0 gap-2 text-xs">
                        <form method="POST" action="{{ route('platform.int.hooks.test', $h) }}">@csrf<button type="submit" class="text-(--color-link) hover:underline">{{ __('platform.int.test') }}</button></form>
                        <form method="POST" action="{{ route('platform.int.hooks.toggle', $h) }}">@csrf<button type="submit" class="text-(--color-link) hover:underline">{{ $h->is_active ? __('platform.int.turn_off') : __('platform.int.turn_on') }}</button></form>
                        <form method="POST" action="{{ route('platform.int.hooks.remove', $h) }}">@csrf<button type="submit" class="text-(--color-danger) hover:underline">{{ __('platform.int.remove') }}</button></form>
                    </span>
                </div>
            @empty<p class="text-sm text-(--color-ink-muted)">{{ __('platform.dash.none') }}</p>@endforelse
            <form method="POST" action="{{ route('platform.int.hooks.store') }}" class="mt-3 space-y-2">@csrf
                <input name="url" type="url" required maxlength="500" placeholder="https://example.com/hooks/managio" aria-label="URL" class="{{ $fl }} w-full font-mono">
                <div class="flex flex-wrap gap-3">@foreach (\App\Core\Platform\Models\CompanyWebhook::EVENTS as $e)
                    <label class="flex items-center gap-1 text-sm"><input type="checkbox" name="events[]" value="{{ $e }}" checked><code class="text-xs">{{ $e }}</code></label>@endforeach</div>
                <x-ui.button type="submit">{{ __('platform.int.add_hook') }}</x-ui.button>
            </form>
            <p class="mt-3 text-xs text-(--color-ink-muted)">{{ __('platform.int.how_hook') }}</p>
            @if ($sends->isNotEmpty())
                <h3 class="mt-3 mb-1 text-sm font-semibold">{{ __('platform.int.recent') }}</h3>
                @foreach ($sends as $s)
                    <p class="text-xs tabular-nums">{{ \Illuminate\Support\Carbon::parse($s->created_at)->format('d M H:i') }} · <code>{{ $s->event }}</code> · {{ $s->status ?? '—' }} · ×{{ $s->attempts }}@if ($s->error) · <span class="text-(--color-danger)">{{ $s->error }}</span>@endif</p>
                @endforeach
            @endif
        </section>

        <section class="{{ $card }} lg:col-span-2" data-int-grants>
            <h2 class="mb-1 font-semibold">{{ __('platform.va.company_title') }}</h2>
            <p class="mb-2 text-xs text-(--color-ink-muted)">{{ __('platform.va.company_note') }}</p>
            @forelse ($grants as $g)
                <div class="flex items-center justify-between gap-2 border-b border-(--color-border) py-1 text-sm">
                    <span>{{ $g->asker?->name }} · {{ $g->hours }}h · <span class="font-semibold">{{ __('platform.va.statuses.'.($g->usable() ? 'granted' : ($g->status === 'granted' ? 'ended' : $g->status))) }}</span>
                        @if ($g->expires_at && $g->usable()) · {{ __('platform.va.until', ['t' => $g->expires_at->format('d M H:i')]) }}@endif
                        <span class="block text-xs text-(--color-ink-muted)">{{ $g->reason }}</span></span>
                    <span class="flex shrink-0 gap-2">
                        @if ($g->status === 'asked')
                            <form method="POST" action="{{ route('platform.int.grants.decide', $g) }}">@csrf<input type="hidden" name="decision" value="grant"><x-ui.button type="submit">{{ __('platform.va.grant') }}</x-ui.button></form>
                            <form method="POST" action="{{ route('platform.int.grants.decide', $g) }}">@csrf<input type="hidden" name="decision" value="refuse"><x-ui.button tone="secondary" type="submit">{{ __('platform.va.refuse') }}</x-ui.button></form>
                        @elseif ($g->usable())
                            <form method="POST" action="{{ route('platform.int.grants.decide', $g) }}">@csrf<input type="hidden" name="decision" value="revoke"><x-ui.button tone="secondary" type="submit">{{ __('platform.va.revoke') }}</x-ui.button></form>
                        @endif
                    </span>
                </div>
            @empty<p class="text-sm text-(--color-ink-muted)">{{ __('platform.dash.none') }}</p>@endforelse
        </section>
    </div>
</x-layouts.app>
