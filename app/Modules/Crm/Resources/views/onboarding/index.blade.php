{{--
    ⭐ চালু করার সারি — এক কার্ডে এক দোকান, পাঁচ ধাপের চিহ্ন; একই ধাপে বেশি দিন হলে লাল ([[OnboardingController]]; মালিক, ২২ ডিসেম্বর ২০২৬)।
    ⓘ বোর্ড, তালিকা নয় — সারির ঘর নয়, ধাপের চিহ্ন; প্রতিটা কার্ডে "পরের ধাপ" বোতাম আর যাচাইয়ের লিংক।
--}}
@php
    $steps = \App\Modules\Crm\Models\Onboarding::STEPS;
    $live = $rows->filter(fn ($r) => $r->isLive())->count();
    $red = $rows->filter(fn ($r) => ! $r->isLive() && $r->daysInStep() >= $stuck)->count();
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::onboarding.title') }}</x-slot:title>

    <x-ui.page-header :title="__('crm::onboarding.title')" :subtitle="__('crm::onboarding.lead', ['days' => $stuck])" />

    <div class="space-y-4" data-crm-onboarding>
        <x-ui.errors />
        @if (session('status'))
            <p class="rounded-(--radius-card) border border-(--color-success) bg-(--color-surface-card) p-3 text-sm font-semibold text-(--color-success)" role="status">{{ session('status') }}</p>
        @endif

        <p class="text-sm" data-onboarding-sums>{{ __('crm::onboarding.sums', ['all' => $rows->count(), 'live' => $live, 'red' => $red]) }}</p>

        @if ($rows->isEmpty())
            <p class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm text-(--color-ink-muted)">{{ __('crm::onboarding.none') }}</p>
        @endif

        <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($rows as $r)
                @php($late = ! $r->isLive() && $r->daysInStep() >= $stuck)
                <article data-onboarding-row="{{ $r->public_id }}" data-step="{{ $r->step }}" data-late="{{ $late ? '1' : '0' }}"
                         @class(['rounded-(--radius-card) border bg-(--color-surface-card) p-4', 'border-(--color-danger)' => $late, 'border-(--color-border)' => ! $late])>
                    <header class="mb-2 flex items-start justify-between gap-2">
                        <div>
                            <h2 class="font-semibold">{{ $r->shop_name }}</h2>
                            @if ($r->visit)
                                <a class="text-xs text-(--color-link) underline" href="{{ route('crm.shop_visit.show', $r->visit->public_id) }}">{{ $r->visit->document_no }}</a>
                            @endif
                        </div>
                        @if ($r->isLive())
                            <x-ui.badge tone="success">{{ __('crm::onboarding.step_5') }}</x-ui.badge>
                        @else
                            <x-ui.badge :tone="$late ? 'danger' : 'pending'">{{ __('crm::onboarding.days', ['n' => $r->daysInStep()]) }}</x-ui.badge>
                        @endif
                    </header>
                    <ol class="mb-3 space-y-1 text-sm">
                        @foreach ($steps as $n => $field)
                            <li class="flex items-center justify-between gap-2" data-onboarding-step="{{ $n }}" data-done="{{ $r->{$field} ? '1' : '0' }}">
                                <span @class(['font-semibold' => $n === $r->step, 'text-(--color-ink-muted)' => $r->{$field} === null])>{{ $n }} · {{ __('crm::onboarding.step_'.$n) }}</span>
                                <span class="tabular-nums text-xs text-(--color-ink-muted)">{{ $r->{$field}?->format('d-m-Y') ?? '—' }}</span>
                            </li>
                        @endforeach
                    </ol>
                    @if ($r->note)<p class="mb-2 text-xs">{{ $r->note }}</p>@endif
                    @unless ($r->isLive())
                        <form method="POST" action="{{ route('crm.onboarding.next', $r->public_id) }}" class="flex items-end gap-2">
                            @csrf
                            {{-- ⓘ কোন ধাপ থেকে এগোনো — দুজন একসাথে চাপলে দ্বিতীয়টা একটা ধাপ ডিঙিয়ে যেত ([[Onboardings::advance()]]) --}}
                            <input type="hidden" name="from" value="{{ $r->step }}">
                            <x-ui.field name="note" maxlength="500" :label="__('crm::onboarding.note')" class="flex-1" />
                            <x-ui.button type="submit" tone="primary" data-onboarding-next>{{ __('crm::onboarding.next', ['step' => __('crm::onboarding.step_'.($r->step + 1))]) }}</x-ui.button>
                        </form>
                    @endunless
                </article>
            @endforeach
        </div>
    </div>
</x-layouts.app>
