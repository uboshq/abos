{{-- ⭐ প্রতিটা পাতার নিচে নিজের ইতিহাস — কে, কখন, কী, আগে → পরে, কেন (মালিক, ১৫ ডিসেম্বর ২০২৬: "প্রত্যেকটা জায়গাতে অডিট হিস্ট্রি থাকবে") --}}
@php
    $auditRows = \App\Core\Platform\Models\PlatformEvent::query()->with(['user', 'company'])->whereIn('action', $actions)->latest('id')->limit(15)->get();
    $ath = 'border-b border-(--color-border) px-3 py-1.5 text-left text-xs font-semibold text-(--color-ink-muted)';
    $atd = 'border-b border-(--color-border) px-3 py-1.5 text-xs';
@endphp
<details class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-3" data-platform-page-audit>
    <summary class="cursor-pointer text-sm font-semibold">{{ __('platform.history') }} ({{ $auditRows->count() }}) · <a class="font-normal text-(--color-link) hover:underline" href="{{ route('platform.activity.index', count($actions) === 1 ? ['action' => $actions[0]] : []) }}">{{ __('platform.dash.all_activity') }} →</a></summary>
    @if ($auditRows->isEmpty())
        <p class="mt-2 text-sm text-(--color-ink-muted)">{{ __('platform.no_history') }}</p>
    @else
        <div class="mt-2 overflow-x-auto"><table class="ui-grid w-full">
            <thead><tr><th class="{{ $ath }}">{{ __('platform.activity.when') }}</th><th class="{{ $ath }}">{{ __('platform.activity.who') }}</th><th class="{{ $ath }}">{{ __('platform.activity.company') }}</th><th class="{{ $ath }}">{{ __('platform.activity.what') }}</th><th class="{{ $ath }}">{{ __('platform.activity.change') }}</th><th class="{{ $ath }}">{{ __('platform.activity.reason') }}</th></tr></thead>
            <tbody>
            @foreach ($auditRows as $e)
                <tr @class(['bg-(--color-danger)/5' => $e->major])><td class="{{ $atd }} whitespace-nowrap">{{ $e->created_at?->translatedFormat('j M Y, g:i A') }}</td><td class="{{ $atd }}">{{ $e->user?->name ?? __('platform.activity.system') }}</td><td class="{{ $atd }}">{{ $e->company?->name() ?? '—' }}</td>
                    <td class="{{ $atd }}">{{ \Illuminate\Support\Facades\Lang::has('platform.event.'.$e->action) ? __('platform.event.'.$e->action) : $e->action }} · {{ $e->field }}</td>
                    <td class="{{ $atd }}">{{ \Illuminate\Support\Str::limit((string) $e->before, 50) }} → {{ \Illuminate\Support\Str::limit((string) $e->after, 50) }}</td><td class="{{ $atd }}">{{ $e->reason }}</td></tr>
            @endforeach
            </tbody>
        </table></div>
    @endif
</details>
