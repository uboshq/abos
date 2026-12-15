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
    @php
        $isLive = fn ($a) => ! $a->withdrawn_at && $a->starts_at->lte(now()) && (! $a->ends_at || $a->ends_at->gte(now()));
        $annColumns = [
            ['key' => 'kind', 'label' => __('platform.ann.kind'), 'width' => '9rem', 'render' => fn ($a) => new \Illuminate\Support\HtmlString(e(__('platform.ann.kinds.'.$a->kind)).($a->version ? ' <span class="text-xs">v'.e($a->version).'</span>' : '').'<span class="block text-xs '.($a->level === 'danger' ? 'text-(--color-danger)' : ($a->level === 'warning' ? 'text-(--color-warning-ink)' : 'text-(--color-ink-muted)')).'">'.e(__('platform.ann.levels.'.$a->level)).'</span>')],
            ['key' => 'head', 'label' => __('platform.ann.head'), 'wrap' => true, 'render' => fn ($a) => new \Illuminate\Support\HtmlString('<span class="font-medium">'.e($a->title).'</span>'.($a->body ? '<span class="block text-xs text-(--color-ink-muted)">'.e(\Illuminate\Support\Str::limit($a->body, 160)).'</span>' : ''))],
            ['key' => 'when', 'label' => __('platform.ann.when'), 'width' => '12rem', 'render' => fn ($a) => $a->starts_at->translatedFormat('j M, g:i A').' → '.($a->ends_at?->translatedFormat('j M, g:i A') ?? '∞')],
            ['key' => 'plan', 'label' => __('platform.col_plan'), 'width' => '9rem', 'render' => fn ($a) => $plans->firstWhere('id', $a->platform_plan_id)?->name() ?? __('platform.ann.everyone')],
            ['key' => 'state', 'label' => __('platform.ann.state'), 'width' => '7rem', 'render' => fn ($a) => new \Illuminate\Support\HtmlString(\Illuminate\Support\Facades\Blade::render('<x-ui.badge :tone="$t">{{ $l }}</x-ui.badge>', ['t' => $isLive($a) ? 'success' : 'draft', 'l' => $a->withdrawn_at ? __('platform.ann.withdrawn_tag') : ($isLive($a) ? __('platform.ann.live') : '—')]))],
        ];
        $canLife = auth()->user()->can('platform.lifecycle');
    @endphp
    @if ($canLife)
        @component('platform._new-panel', ['id' => 'new-announcement', 'title' => __('platform.ann.new'), 'open' => $errors->any()])
            <form method="POST" action="{{ route('platform.announcements.store') }}" class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4 items-end">@csrf
                
                    <label class="text-sm">{{ __('platform.ann.kind') }}<select name="kind" class="{{ $field }}">@foreach (\App\Core\Platform\Models\PlatformAnnouncement::KINDS as $k)<option value="{{ $k }}">{{ __('platform.ann.kinds.'.$k) }}</option>@endforeach</select></label>
                    <label class="text-sm">{{ __('platform.ann.level') }}<select name="level" class="{{ $field }}">@foreach (\App\Core\Platform\Models\PlatformAnnouncement::LEVELS as $k)<option value="{{ $k }}">{{ __('platform.ann.levels.'.$k) }}</option>@endforeach</select></label>
                
                <label class="block text-sm">{{ __('platform.ann.head') }}<input name="title" required maxlength="191" class="{{ $field }}"></label>
                <label class="block text-sm sm:col-span-2 xl:col-span-4">{{ __('platform.ann.body') }}<textarea name="body" rows="2" maxlength="5000" class="mt-1 w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) p-2"></textarea></label>
                
                    <label class="text-sm">{{ __('platform.ann.version') }}<input name="version" maxlength="24" placeholder="1.6.0" class="{{ $field }}"></label>
                    <label class="text-sm">{{ __('platform.col_plan') }}<select name="platform_plan_id" class="{{ $field }}"><option value="">{{ __('platform.ann.everyone') }}</option>@foreach ($plans as $p)<option value="{{ $p->id }}">{{ $p->name() }}</option>@endforeach</select></label>
                    <label class="text-sm">{{ __('platform.ann.starts') }}<input type="datetime-local" name="starts_at" required value="{{ now()->format('Y-m-d\TH:i') }}" class="{{ $field }}"></label>
                    <label class="text-sm">{{ __('platform.ann.ends') }}<input type="datetime-local" name="ends_at" class="{{ $field }}"></label>
                
                <x-ui.button type="submit">{{ __('platform.ann.publish') }}</x-ui.button>
            </form>
        @endcomponent
    @endif
    @include('platform._listpage', ['barTitle' => __('platform.ann.title'), 'columns' => $annColumns, 'rows' => $items, 'sortKeys' => ['newest', 'oldest'],
        'new' => $canLife ? [__('platform.ann.new'), '#new-announcement'] : null,
        'rowMenu' => $canLife ? fn ($a) => $a->withdrawn_at ? null : view('platform._row-post', ['items' => [[__('platform.ann.withdraw'), route('platform.announcements.withdraw', $a), 'trash', 'post', 'danger']]]) : null])
    @include('platform._audit', ['actions' => ['announcement']])
</x-layouts.app>
