{{-- ⭐ CRM চতুর্থ ফাঁক ২৯ — সম্ভাব্য দ্বিগুণ ([[DuplicateReportController]], [[PossibleDuplicates]]) --}}
@inject('fieldGuard', 'App\Modules\Crm\Services\FieldGuard')
@php
    // ⭐ ছাঁকনি — ধরন আগের চাবিতেই (`kind`), এখন সব তালিকার একই প্যানেলে (মালিক, ৩০ ডিসেম্বর ২০২৬); উপরের তিন লিংকও থাকে
    $filters = \App\Core\ListFilter\Facets::panel([\App\Core\ListFilter\Facets::one('kind', __('crm::duplicates.title'), collect(\App\Modules\Crm\Services\PossibleDuplicates::KINDS)->mapWithKeys(fn ($k) => [$k => __('crm::duplicates.kinds.'.$k)])->all(), $kind)]);
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::duplicates.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::duplicates.title')" :subtitle="__('crm::duplicates.title_note')" />
    </x-slot:header>

    <x-ui.errors />
    <x-ui.saved />

    <nav class="mb-3 flex gap-3 text-sm" aria-label="{{ __('crm::duplicates.title') }}">
        @foreach (\App\Modules\Crm\Services\PossibleDuplicates::KINDS as $k)
            <a href="{{ route('crm.duplicates.index', ['kind' => $k]) }}" @class(['underline', 'font-semibold' => $kind === $k])>{{ __('crm::duplicates.kinds.' . $k) }}</a>
        @endforeach
    </nav>
    <x-ui.filtered-list :filters="$filters">

    <p data-duplicates-totals class="mb-1 text-sm">{{ __('crm::duplicates.totals', $totals) }}</p>
    @if ($kind === 'leads')
        <p data-merge-on-lead class="mb-3 text-xs text-(--color-ink-muted)">{{ __('crm::duplicates.merge_on_lead') }}</p>
    @endif
    @if ($capped)
        <p class="mb-3 text-xs text-(--color-ink-muted)">{{ __('crm::duplicates.capped', ['n' => \App\Modules\Crm\Services\PossibleDuplicates::MOST]) }}</p>
    @endif

    @if ($groups->isEmpty())
        <x-ui.empty-state :message="__('crm::duplicates.none')" />
    @else
        @foreach ($groups as $g)
            <section data-boxed data-duplicate-group class="mb-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <p class="mb-2 flex flex-wrap items-center gap-2 text-sm">
                    <x-ui.badge tone="pending">{{ __('crm::duplicates.why.' . $g['why']) }}</x-ui.badge>
                    <span class="text-(--color-ink-muted)">{{ $branches[$g['branch_id']] ?? '—' }}</span>
                </p>
                <ul class="mb-2 text-sm">
                    @foreach ($g['members'] as $m)
                        <li>
                            <a class="text-(--color-link) hover:underline" href="{{ $m['url'] }}">{{ $m['name'] }}</a>
                            <span class="text-xs text-(--color-ink-muted)">{{ collect([$m['label'], $fieldGuard->phone($m['phone']), $fieldGuard->email($m['email'])])->filter()->implode(' · ') }}</span>
                        </li>
                    @endforeach
                </ul>
                @if ($canManage)
                    <form method="POST" action="{{ route('crm.duplicates.dismiss') }}">
                        @csrf
                        <input type="hidden" name="kind" value="{{ $kind }}">
                        @foreach ($g['members'] as $m)
                            <input type="hidden" name="ids[]" value="{{ $m['id'] }}">
                        @endforeach
                        <x-ui.button type="submit" tone="secondary">{{ __('crm::duplicates.not_same') }}</x-ui.button>
                    </form>
                @endif
            </section>
        @endforeach
        <x-ui.pager :rows="$groups" />
        <x-ui.list-totals :rows="$groups" />
    @endif
    </x-ui.filtered-list>
</x-layouts.app>
