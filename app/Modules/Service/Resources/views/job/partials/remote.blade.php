{{-- ⭐ সার্ভিসের ফাঁক ১৫০ — দূর থেকে সাপোর্টের সেশন (আইডি/পাসওয়ার্ড রাখা হয় না) --}}
@php($remotes = \App\Modules\Service\Models\RemoteSession::query()->with('author')->where('job_card_id', $job->id)->orderByDesc('started_at')->get())
@php($remoteOpen = in_array($job->status, array_values(array_diff(\App\Modules\Service\Models\JobCard::OPEN_STATES, [\App\Modules\Service\Models\JobCard::READY])), true))
@if ($remotes->isNotEmpty() || ($remoteOpen && auth()->user()?->can('update', $job)))
    <details data-boxed data-remote-sessions class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" {{ $remotes->isNotEmpty() ? 'open' : '' }}>
        <summary class="cursor-pointer font-semibold">{{ __('service::field.remote_title') }}
            @if ($remotes->isNotEmpty()) · <span data-remote-total>{{ __('service::field.remote_total', ['n' => $remotes->count(), 'minutes' => $remotes->sum('minutes')]) }}</span> @endif
        </summary>
        @if ($remotes->isNotEmpty())
            <ul class="mt-2 divide-y divide-(--color-border) text-sm">
                @foreach ($remotes as $r)
                    <li class="py-1.5">{{ $r->started_at->format('d/m H:i') }} · {{ __('service::field.remote_via_is.'.$r->via) }} · {{ $r->minutes }} {{ __('service::field.minutes') }}
                        · <b>{{ __('service::field.remote_outcome_is.'.$r->outcome) }}</b>{{ $r->note ? ' · '.$r->note : '' }}
                        <span class="text-(--color-ink-muted)">· {{ $r->author?->name }}</span></li>
                @endforeach
            </ul>
        @endif
        @if ($remoteOpen)
            @can('update', $job)
                <form method="POST" action="{{ route('service.job.remote', ['job' => $job->id]) }}" class="mt-3 grid gap-2 sm:grid-cols-6">
                    @csrf
                    <x-ui.select name="via" :label="__('service::field.remote_via')" required
                        :options="collect(\App\Modules\Service\Models\RemoteSession::VIAS)->mapWithKeys(fn ($v) => [$v => __('service::field.remote_via_is.'.$v)])->all()" />
                    <x-ui.field type="datetime-local" name="started_at" :label="__('service::field.remote_started')" required />
                    <x-ui.field type="number" name="minutes" :label="__('service::field.minutes')" min="1" max="600" required />
                    <x-ui.select name="outcome" :label="__('service::field.remote_outcome')" required placeholder="—"
                        :options="collect(\App\Modules\Service\Models\RemoteSession::OUTCOMES)->mapWithKeys(fn ($o) => [$o => __('service::field.remote_outcome_is.'.$o)])->all()" />
                    <x-ui.field name="note" id="remote_note" :label="__('service::field.note')" />
                    <div class="flex items-end"><x-ui.button type="submit" tone="secondary">{{ __('service::field.remote_add') }}</x-ui.button></div>
                </form>
                <p class="mt-1 text-xs text-(--color-ink-muted)">{{ __('service::field.remote_no_secrets') }}</p>
            @endcan
        @endif
    </details>
@endif
