{{-- ⭐ প্ল্যাটফর্ম › কর্মীর কাজের খাতা — কে, কোন কোম্পানিতে, কী, আগে→পরে, কারণ, কোথা থেকে, কখন; বড় কাজ লাল (মালিক, ১৫ ডিসেম্বর ২০২৬) --}}
@php
    $card = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $field = 'h-(--spacing-field) rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3';
    $th = 'border-b border-(--color-border) px-3 py-2 text-left text-xs font-semibold text-(--color-ink-muted)';
    $td = 'border-b border-(--color-border) px-3 py-2 text-sm align-top';
    $label = fn (string $a) => \Illuminate\Support\Facades\Lang::has('platform.event.'.$a) ? __('platform.event.'.$a) : $a;
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('platform.activity.title') }}</x-slot:title>
    @include('platform._nav')

    <h1 data-page-title class="mb-1 text-xl font-semibold">{{ __('platform.activity.title') }}</h1>
    <p class="mb-4 text-sm text-(--color-ink-muted)">{{ __('platform.activity.note') }}</p>

    <section class="{{ $card }}" data-platform-activity>
        <form method="GET" class="mb-3 flex flex-wrap items-end gap-2">
            <select name="user_id" aria-label="{{ __('platform.activity.who') }}" class="{{ $field }}"><option value="">{{ __('platform.activity.all_staff') }}</option>
                @foreach ($staff as $s)<option value="{{ $s->id }}" @selected((string) request('user_id') === (string) $s->id)>{{ $s->name }}</option>@endforeach</select>
            <select name="company_id" aria-label="{{ __('platform.activity.company') }}" class="{{ $field }}"><option value="">{{ __('platform.activity.all_companies') }}</option>
                @foreach ($companies as $c)<option value="{{ $c->id }}" @selected((string) request('company_id') === (string) $c->id)>{{ $c->name() }}</option>@endforeach</select>
            <select name="action" aria-label="{{ __('platform.activity.what') }}" class="{{ $field }}"><option value="">{{ __('platform.activity.all_actions') }}</option>
                @foreach ($actions as $a)<option value="{{ $a }}" @selected(request('action') === $a)>{{ $label($a) }}</option>@endforeach</select>
            <label class="text-xs text-(--color-ink-muted)">{{ __('platform.activity.from') }}<input type="date" name="from" value="{{ request('from') }}" class="{{ $field }} block"></label>
            <label class="text-xs text-(--color-ink-muted)">{{ __('platform.activity.to') }}<input type="date" name="to" value="{{ request('to') }}" class="{{ $field }} block"></label>
            <label class="flex h-(--spacing-field) items-center gap-1 text-sm"><input type="checkbox" name="major" value="1" @checked(request('major'))> {{ __('platform.activity.major_only') }}</label>
            <x-ui.button tone="secondary" type="submit">{{ __('platform.activity.filter') }}</x-ui.button>
        </form>

        @if ($events->isEmpty())
            <p class="text-sm text-(--color-ink-muted)">{{ __('platform.activity.none') }}</p>
        @else
            <div class="overflow-x-auto"><table class="ui-grid w-full">
                <thead><tr><th class="{{ $th }}">{{ __('platform.activity.when') }}</th><th class="{{ $th }}">{{ __('platform.activity.who') }}</th><th class="{{ $th }}">{{ __('platform.activity.company') }}</th><th class="{{ $th }}">{{ __('platform.activity.what') }}</th><th class="{{ $th }}">{{ __('platform.activity.change') }}</th><th class="{{ $th }}">{{ __('platform.activity.reason') }}</th><th class="{{ $th }}">{{ __('platform.activity.where') }}</th></tr></thead>
                <tbody>
                @foreach ($events as $e)
                    <tr data-event="{{ $e->action }}" @class(['bg-(--color-danger)/5' => $e->major])>
                        <td class="{{ $td }} whitespace-nowrap tabular-nums">{{ $e->created_at?->translatedFormat('j M Y, g:i A') }}</td>
                        <td class="{{ $td }}">{{ $e->user?->name ?? __('platform.activity.system') }}@if ($e->user?->platform_role)<span class="block text-xs text-(--color-ink-muted)">{{ __('platform.roles.'.$e->user->platform_role) }}</span>@endif</td>
                        <td class="{{ $td }}">@if ($e->company)<a class="text-(--color-link) hover:underline" href="{{ route('platform.company.show', $e->company) }}">{{ $e->company->name() }}</a>@else — @endif</td>
                        <td @class([$td, 'font-semibold text-(--color-danger)' => $e->major])>{{ $label((string) $e->action) }}@if ($e->major)<span class="ms-1 rounded-full bg-(--color-danger) px-1.5 text-[10px] text-white">{{ __('platform.activity.major') }}</span>@endif @if ($e->field)<span class="block text-xs font-normal text-(--color-ink-muted)">{{ $e->field }}</span>@endif</td>
                        <td class="{{ $td }} max-w-xs break-words">{{ \Illuminate\Support\Str::limit((string) $e->before, 80) }} → {{ \Illuminate\Support\Str::limit((string) $e->after, 80) }}</td>
                        <td class="{{ $td }} max-w-xs break-words">{{ $e->reason }}</td>
                        <td class="{{ $td }} text-xs text-(--color-ink-muted)">{{ $e->ip ?: '—' }}@if ($e->agent)<span class="block max-w-[14rem] truncate" title="{{ $e->agent }}">{{ $e->agent }}</span>@endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
            <x-ui.pager :rows="$events" />
        @endif
    </section>
</x-layouts.app>
