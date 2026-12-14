{{-- ⭐ প্ল্যাটফর্ম › দুইজনের সই — অপেক্ষার বড় কাজ; যিনি চেয়েছেন তিনি নিজে মঞ্জুর করতে পারেন না (১৬ ডিসেম্বর ২০২৬) --}}
@php
    $card = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $th = 'border-b border-(--color-border) px-3 py-2 text-left text-xs font-semibold text-(--color-ink-muted)';
    $td = 'border-b border-(--color-border) px-3 py-2 text-sm align-top';
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('platform.two.title') }}</x-slot:title>
    @include('platform._nav')
    <h1 data-page-title class="mb-1 text-xl font-semibold">{{ __('platform.two.title') }}</h1>
    <p class="mb-4 text-sm text-(--color-ink-muted)">{{ \App\Core\Platform\TwoPerson::on() ? __('platform.two.note_on') : __('platform.two.note_off') }}</p>
    @if ($errors->any())<div class="mb-4 rounded-(--radius-card) border border-(--color-danger) p-3 text-sm text-(--color-danger)" role="alert">@foreach ($errors->all() as $err)<p>{{ $err }}</p>@endforeach</div>@endif
    <section class="{{ $card }}" data-platform-approvals>
        @if ($rows->isEmpty())<p class="text-sm text-(--color-ink-muted)">{{ __('platform.dash.none') }}</p>@else
        <table class="ui-grid w-full"><thead><tr><th class="{{ $th }}">#</th><th class="{{ $th }}">{{ __('platform.two.kind') }}</th><th class="{{ $th }}">{{ __('platform.col_company') }}</th><th class="{{ $th }}">{{ __('platform.two.asked') }}</th><th class="{{ $th }}">{{ __('platform.reason') }}</th><th class="{{ $th }}">{{ __('platform.bill.status') }}</th></tr></thead><tbody>
        @foreach ($rows as $r)
            <tr><td class="{{ $td }}">{{ $r->id }}</td><td class="{{ $td }} font-semibold text-(--color-danger)">{{ __('platform.two.kinds.'.$r->kind) }}</td><td class="{{ $td }}">{{ $r->company_name ?? '—' }}</td>
                <td class="{{ $td }} text-xs">{{ $r->asker }}<br>{{ \Illuminate\Support\Carbon::parse($r->created_at)->translatedFormat('j M, g:i A') }}</td><td class="{{ $td }}">{{ $r->reason }}</td>
                <td class="{{ $td }}">
                    @if ($r->status === 'waiting')
                        @can('platform.lifecycle')
                            <form method="POST" action="{{ route('platform.approvals.decide', $r->id) }}" class="flex flex-wrap gap-1">@csrf
                                <input name="note" required minlength="3" maxlength="500" placeholder="{{ __('platform.two.note') }}" aria-label="{{ __('platform.two.note') }}" class="h-(--spacing-field) min-w-0 flex-1 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2">
                                <x-ui.button tone="success" type="submit" name="approve" value="1">{{ __('platform.two.approve') }}</x-ui.button>
                                <x-ui.button tone="danger" type="submit" name="approve" value="0">{{ __('platform.two.refuse') }}</x-ui.button>
                            </form>
                        @endcan
                    @else
                        {{ __('platform.two.statuses.'.$r->status) }} — {{ $r->decider }}<span class="block text-xs text-(--color-ink-muted)">{{ $r->decision_note }}</span>
                    @endif
                </td></tr>
        @endforeach
        </tbody></table>@endif
    </section>
    @include('platform._audit', ['actions' => ['two_person']])
</x-layouts.app>
