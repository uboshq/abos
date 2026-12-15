{{-- ⭐ কোম্পানির পাতা › নিয়ন্ত্রণ — ফিচার, legal hold, নিজস্ব ডোমেইন, SLA চুক্তি (১৬ ডিসেম্বর ২০২৬) --}}
@php
    $feats = \Illuminate\Support\Facades\DB::table('platform_features')->orderBy('key')->get();
    $own = \Illuminate\Support\Facades\DB::table('platform_company_features')->where('company_id', $company->id)->pluck('is_on', 'platform_feature_id');
    $domains = \Illuminate\Support\Facades\DB::table('company_domains')->where('company_id', $company->id)->orderBy('id')->get();
    $contracts = \Illuminate\Support\Facades\DB::table('platform_contracts')->where('company_id', $company->id)->orderByDesc('starts_on')->get();
    $mini = 'h-(--spacing-field) rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2';
@endphp
<section id="controls" class="{{ $card }} scroll-mt-20 lg:col-span-2" data-platform-controls>
    <h2 class="mb-3 font-semibold">{{ __('platform.ctl.title') }}</h2>
    <div class="grid gap-4 lg:grid-cols-2">
        <div>
            <h3 class="mb-1 text-sm font-semibold">{{ __('platform.feat.title') }}</h3>
            @forelse ($feats as $f)
                @php $state = $own->has($f->id) ? ($own[$f->id] ? 'on' : 'off') : 'default'; $eff = $state === 'default' ? (bool) $f->default_on : $state === 'on'; @endphp
                <form method="POST" action="{{ route('platform.features.company', $company) }}" class="flex items-center gap-2 border-b border-(--color-border) py-1 text-sm">@csrf
                    <input type="hidden" name="feature" value="{{ $f->id }}">
                    <span @class(['size-2 rounded-full', 'bg-(--color-success)' => $eff, 'bg-(--color-border)' => ! $eff])></span><span class="flex-1">{{ $f->name }}</span>
                    <select name="to" aria-label="{{ $f->name }}" class="{{ $mini }} text-xs">@foreach (['default', 'on', 'off'] as $o)<option value="{{ $o }}" @selected($state === $o)>{{ __('platform.feat.state_'.$o) }}</option>@endforeach</select>
                    @can('platform.shape')<x-ui.button tone="secondary" type="submit">{{ __('platform.save') }}</x-ui.button>@endcan
                </form>
            @empty<p class="text-sm text-(--color-ink-muted)">{{ __('platform.dash.none') }}</p>@endforelse

            <h3 class="mt-4 mb-1 text-sm font-semibold">{{ __('platform.hold.title') }}</h3>
            <p class="mb-2 text-xs text-(--color-ink-muted)">{{ __('platform.hold.note') }}</p>
            @if ($company->legal_hold_at)<p class="mb-2 text-sm font-semibold text-(--color-danger)">{{ __('platform.hold.active', ['when' => \Illuminate\Support\Carbon::parse($company->legal_hold_at)->translatedFormat('j M Y')]) }} — {{ $company->legal_hold_reason }}</p>@endif
            @can('platform.lifecycle')
                <form method="POST" action="{{ route('platform.hold', $company) }}" class="flex gap-2">@csrf
                    <input name="reason" required minlength="5" maxlength="500" placeholder="{{ __('platform.reason') }}" aria-label="{{ __('platform.reason') }}" class="{{ $mini }} min-w-0 flex-1">
                    <x-ui.button :tone="$company->legal_hold_at ? 'secondary' : 'danger'" type="submit">{{ $company->legal_hold_at ? __('platform.hold.lift') : __('platform.hold.put') }}</x-ui.button></form>
            @endcan
        </div>
        <div>
            <h3 class="mb-1 text-sm font-semibold">{{ __('platform.dom.title') }}</h3>
            <p class="mb-2 text-xs text-(--color-ink-muted)">{{ __('platform.dom.note') }}</p>
            @foreach ($domains as $d)
                <div class="mb-2 rounded-(--radius-field) border border-(--color-border) p-2 text-sm">
                    <div class="flex items-center gap-2"><span class="font-mono font-semibold">{{ $d->host }}</span><span @class(['ms-auto text-xs', 'text-(--color-success)' => $d->status === 'verified', 'text-(--color-danger)' => $d->status === 'failed'])>{{ __('platform.dom.status_'.$d->status) }}</span></div>
                    @if ($d->status !== 'verified')<p class="mt-1 break-all text-xs">TXT <span class="font-mono">_managio-verify.{{ $d->host }}</span> = <span class="font-mono">{{ $d->token }}</span></p>@endif
                    @if ($d->last_check)<p class="text-xs text-(--color-ink-muted)">{{ $d->last_check }}</p>@endif
                    @can('platform.shape')<div class="mt-1 flex gap-2">
                        <form method="POST" action="{{ route('platform.domains.verify', [$company, $d->id]) }}">@csrf<x-ui.button tone="secondary" type="submit">{{ __('platform.dom.verify') }}</x-ui.button></form>
                        <form method="POST" action="{{ route('platform.domains.remove', [$company, $d->id]) }}">@csrf<x-ui.button tone="danger" type="submit">{{ __('platform.dom.remove') }}</x-ui.button></form></div>@endcan
                </div>
            @endforeach
            @can('platform.shape')
                <form method="POST" action="{{ route('platform.domains.store', $company) }}" class="flex gap-2">@csrf
                    <input name="host" required maxlength="191" placeholder="erp.example.com" aria-label="{{ __('platform.dom.title') }}" class="{{ $mini }} min-w-0 flex-1 font-mono">
                    <x-ui.button tone="secondary" type="submit">{{ __('platform.dom.add') }}</x-ui.button></form>
            @endcan

            <h3 class="mt-4 mb-1 text-sm font-semibold">{{ __('platform.sla.title') }}</h3>
            @foreach ($contracts as $k)
                <p class="border-b border-(--color-border) py-1 text-sm"><span class="font-semibold">{{ __('platform.sla.levels.'.$k->sla) }}</span> · {{ __('platform.sla.hours', ['h' => $k->response_hours]) }}@if ($k->uptime_percent) · {{ $k->uptime_percent }}%@endif · {{ $k->starts_on }} → {{ $k->ends_on ?? '∞' }}@if ($k->note)<span class="block text-xs text-(--color-ink-muted)">{{ $k->note }}</span>@endif</p>
            @endforeach
            @can('platform.plans')
                <form method="POST" action="{{ route('platform.contracts.store', $company) }}" class="mt-2 grid grid-cols-2 gap-2 text-sm">@csrf
                    <select name="sla" aria-label="{{ __('platform.sla.title') }}" class="{{ $mini }}">@foreach (['standard', 'priority', 'enterprise'] as $l)<option value="{{ $l }}">{{ __('platform.sla.levels.'.$l) }}</option>@endforeach</select>
                    <input name="response_hours" type="number" min="1" max="168" required value="24" aria-label="{{ __('platform.sla.response') }}" title="{{ __('platform.sla.response') }}" class="{{ $mini }}">
                    <input name="starts_on" type="date" required value="{{ today()->toDateString() }}" aria-label="{{ __('platform.discount.starts_on') }}" class="{{ $mini }}">
                    <input name="ends_on" type="date" aria-label="{{ __('platform.discount.ends_on') }}" class="{{ $mini }}">
                    <input name="uptime_percent" inputmode="decimal" placeholder="99.5" aria-label="{{ __('platform.sla.uptime') }}" class="{{ $mini }}">
                    <input name="note" maxlength="500" placeholder="{{ __('platform.coupon.note_label') }}" aria-label="{{ __('platform.coupon.note_label') }}" class="{{ $mini }}">
                    <div class="col-span-2"><x-ui.button tone="secondary" type="submit">{{ __('platform.sla.add') }}</x-ui.button></div>
                </form>
            @endcan
        </div>
    </div>
</section>

{{-- ⭐ সাপোর্টের "কোম্পানির চোখে দেখা" (সম্মতি সহ) আর সিস্টেম অ্যাডমিন থেকে সরে আসা ছবির মাপ — ১৬ ডিসেম্বর ২০২৬ --}}
@php $mini2 = 'h-(--spacing-field) rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 text-sm'; @endphp
<section class="mt-4 grid gap-4 lg:grid-cols-2" data-platform-support-view>
    <div class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <h2 class="mb-1 font-semibold">{{ __('platform.va.title') }}</h2>
        <p class="mb-2 text-xs text-(--color-ink-muted)">{{ __('platform.va.note') }}</p>
        @error('view_as')<p role="alert" class="mb-2 text-sm text-(--color-danger)">{{ $message }}</p>@enderror
        @foreach ($grants as $g)
            <div class="flex items-center justify-between gap-2 border-b border-(--color-border) py-1 text-sm">
                <span><span class="font-semibold">{{ __('platform.va.statuses.'.($g->usable() ? 'granted' : ($g->status === 'granted' ? 'ended' : $g->status))) }}</span>
                    · {{ $g->asker?->name }} · {{ $g->hours }}h @if ($g->expires_at) · {{ __('platform.va.until', ['t' => $g->expires_at->format('d M H:i')]) }}@endif
                    <span class="block text-xs text-(--color-ink-muted)">{{ $g->reason }}@if ($g->decider) — {{ $g->decider->name }}@endif</span></span>
                @if ($g->usable() && (int) $g->asked_by === (int) auth()->id())
                    <form method="POST" action="{{ route('platform.view_as.start', $g) }}">@csrf<x-ui.button type="submit">{{ __('platform.va.start') }}</x-ui.button></form>
                @endif
            </div>
        @endforeach
        @can('platform.open')
            <form method="POST" action="{{ route('platform.view_as.ask', $company) }}" class="mt-2 flex flex-wrap gap-2">@csrf
                <input name="reason" required maxlength="500" placeholder="{{ __('platform.va.reason') }}" aria-label="{{ __('platform.va.reason') }}" class="{{ $mini2 }} min-w-0 flex-1">
                <select name="hours" aria-label="{{ __('platform.va.hours') }}" class="{{ $mini2 }}">@foreach ([1, 2, 4, 8, 24] as $h)<option value="{{ $h }}" @selected($h === 2)>{{ $h }}h</option>@endforeach</select>
                <x-ui.button tone="secondary" type="submit">{{ __('platform.va.ask') }}</x-ui.button></form>
        @endcan
    </div>
    <div class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-platform-limits>
        <h2 class="mb-1 font-semibold">{{ __('platform.cset.title') }}</h2>
        <p class="mb-2 text-xs text-(--color-ink-muted)">{{ __('platform.cset.note') }}</p>
        <form method="POST" action="{{ route('platform.company.image_limits', $company) }}" class="space-y-1">@csrf
            @foreach ($imageLimits as $key => $l)
                <label class="flex items-center justify-between gap-2 text-sm"><span>{{ __($l['label']) }}</span>
                    <span class="flex items-center gap-1"><input name="limits[{{ $key }}]" type="number" min="20" max="10240" value="{{ $l['value'] }}" @cannot('platform.shape') disabled @endcannot class="{{ $mini2 }} w-24 text-end tabular-nums">KB</span></label>
            @endforeach
            @can('platform.shape')
                <input name="reason" required maxlength="300" placeholder="{{ __('platform.va.reason') }}" aria-label="{{ __('platform.va.reason') }}" class="{{ $mini2 }} mt-2 w-full">
                <x-ui.button tone="secondary" type="submit">{{ __('platform.cset.save') }}</x-ui.button>
            @endcan
        </form>
    </div>
</section>
