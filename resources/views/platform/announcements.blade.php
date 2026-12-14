{{-- ⭐ প্ল্যাটফর্ম › ঘোষণা ও রিলিজ নোট (১৫ ডিসেম্বর ২০২৬, ধাপ D) --}}
@php
    $card = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $field = 'mt-1 h-(--spacing-field) w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3';
    $th = 'border-b border-(--color-border) px-3 py-2 text-left text-xs font-semibold text-(--color-ink-muted)';
    $td = 'border-b border-(--color-border) px-3 py-2 text-sm align-top';
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('platform.ann.title') }}</x-slot:title>
    @include('platform._nav')
    <h1 data-page-title class="mb-1 text-xl font-semibold">{{ __('platform.ann.title') }}</h1>
    <p class="mb-4 text-sm text-(--color-ink-muted)">{{ __('platform.ann.note') }}</p>
    <div class="grid gap-4 lg:grid-cols-3">
        <section class="{{ $card }} lg:col-span-2" data-platform-announcements>
            @if ($items->isEmpty())<p class="text-sm text-(--color-ink-muted)">{{ __('platform.dash.none') }}</p>@else
            <table class="ui-grid w-full"><thead><tr><th class="{{ $th }}">{{ __('platform.ann.kind') }}</th><th class="{{ $th }}">{{ __('platform.ann.head') }}</th><th class="{{ $th }}">{{ __('platform.ann.when') }}</th><th class="{{ $th }}">{{ __('platform.col_plan') }}</th><th class="{{ $th }}"></th></tr></thead><tbody>
            @foreach ($items as $a)
                @php $live = ! $a->withdrawn_at && $a->starts_at->lte(now()) && (! $a->ends_at || $a->ends_at->gte(now())); @endphp
                <tr @class(['opacity-60' => ! $live])>
                    <td class="{{ $td }}">{{ __('platform.ann.kinds.'.$a->kind) }}@if ($a->version) <span class="text-xs">v{{ $a->version }}</span>@endif<span @class(['block text-xs', 'text-(--color-danger)' => $a->level === 'danger', 'text-(--color-warning-ink)' => $a->level === 'warning'])>{{ __('platform.ann.levels.'.$a->level) }}</span></td>
                    <td class="{{ $td }}"><span class="font-medium">{{ $a->title }}</span>@if ($a->body)<span class="block text-xs text-(--color-ink-muted)">{{ \Illuminate\Support\Str::limit($a->body, 160) }}</span>@endif</td>
                    <td class="{{ $td }} whitespace-nowrap text-xs">{{ $a->starts_at->translatedFormat('j M, g:i A') }}<br>→ {{ $a->ends_at?->translatedFormat('j M, g:i A') ?? '∞' }}</td>
                    <td class="{{ $td }} text-xs">{{ $plans->firstWhere('id', $a->platform_plan_id)?->name() ?? __('platform.ann.everyone') }}</td>
                    <td class="{{ $td }}">@if ($a->withdrawn_at)<span class="text-xs">{{ __('platform.ann.withdrawn_tag') }}</span>@else @can('platform.lifecycle')<form method="POST" action="{{ route('platform.announcements.withdraw', $a) }}">@csrf<x-ui.button tone="secondary" type="submit">{{ __('platform.ann.withdraw') }}</x-ui.button></form>@endcan @endif</td>
                </tr>
            @endforeach
            </tbody></table>
            <x-ui.pager :rows="$items" />@endif
        </section>
        @can('platform.lifecycle')
        <section class="{{ $card }}">
            <h2 class="mb-2 font-semibold">{{ __('platform.ann.new') }}</h2>
            <form method="POST" action="{{ route('platform.announcements.store') }}" class="space-y-2">@csrf
                <div class="grid grid-cols-2 gap-2">
                    <label class="text-sm">{{ __('platform.ann.kind') }}<select name="kind" class="{{ $field }}">@foreach (\App\Core\Platform\Models\PlatformAnnouncement::KINDS as $k)<option value="{{ $k }}">{{ __('platform.ann.kinds.'.$k) }}</option>@endforeach</select></label>
                    <label class="text-sm">{{ __('platform.ann.level') }}<select name="level" class="{{ $field }}">@foreach (\App\Core\Platform\Models\PlatformAnnouncement::LEVELS as $k)<option value="{{ $k }}">{{ __('platform.ann.levels.'.$k) }}</option>@endforeach</select></label>
                </div>
                <label class="block text-sm">{{ __('platform.ann.head') }}<input name="title" required maxlength="191" class="{{ $field }}"></label>
                <label class="block text-sm">{{ __('platform.ann.body') }}<textarea name="body" rows="4" maxlength="5000" class="mt-1 w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) p-2"></textarea></label>
                <div class="grid grid-cols-2 gap-2">
                    <label class="text-sm">{{ __('platform.ann.version') }}<input name="version" maxlength="24" placeholder="1.6.0" class="{{ $field }}"></label>
                    <label class="text-sm">{{ __('platform.col_plan') }}<select name="platform_plan_id" class="{{ $field }}"><option value="">{{ __('platform.ann.everyone') }}</option>@foreach ($plans as $p)<option value="{{ $p->id }}">{{ $p->name() }}</option>@endforeach</select></label>
                    <label class="text-sm">{{ __('platform.ann.starts') }}<input type="datetime-local" name="starts_at" required value="{{ now()->format('Y-m-d\TH:i') }}" class="{{ $field }}"></label>
                    <label class="text-sm">{{ __('platform.ann.ends') }}<input type="datetime-local" name="ends_at" class="{{ $field }}"></label>
                </div>
                <x-ui.button type="submit">{{ __('platform.ann.publish') }}</x-ui.button>
            </form>
        </section>
        @endcan
    </div>
    @include('platform._audit', ['actions' => ['announcement']])
</x-layouts.app>
