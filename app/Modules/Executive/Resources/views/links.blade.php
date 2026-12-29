{{--
    মালিকের কেন্দ্র — ভাই-কোম্পানির পক্ষ।

    ⓘ "এই কোম্পানির এই ক্রেতা বা সরবরাহকারী আসলে আমাদের ঐ কোম্পানি।" জোড়া থাকলে গ্রুপের মোট থেকে
    দুইয়ের মাঝের বিক্রি, পাওনা আর দেনা বাদ যায় ([[Eliminations]])। ⛔ নাম মিলিয়ে কিছু আন্দাজ করা হয় না।
--}}
@php
    $abosHead = \App\Core\Support\AbosHead::on();
    $facetPanel = \App\Core\ListFilter\Facets::panel([
        \App\Core\ListFilter\Facets::pick('in', __('executive::links.company'), collect($companies)->mapWithKeys(fn ($c) => [$c['id'] => $c['name']])->all()),
        \App\Core\ListFilter\Facets::pick('kind', __('executive::links.party'), ['customer' => __('executive::links.type_customer'), 'supplier' => __('executive::links.type_supplier')]),
    ]);
@endphp
<x-layouts.app :menu="$menu">
    @include('executive::partials.fit')
    <x-slot:title>{{ __('executive::links.title') }}</x-slot:title>

    <x-ui.filter-layout :filters="$abosHead ? $facetPanel : \App\Core\ListFilter\Facets::panel([])" form="list-form">
    <div data-executive-links class="flex flex-col gap-3">
        @if ($abosHead)
            <form id="list-form" method="GET" class="contents">
                <x-ui.toolbar :title="__('executive::links.title')" :info="__('executive::links.explain')" :search="false" :export="false" :share="false"
                              :facets="$facetPanel" :quiet="['company']">
                    <x-slot:picker>
                        <select name="company" aria-label="{{ __('executive::links.company') }}" data-action="submit-form"
                                class="h-(--spacing-field-compact) rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 text-sm">
                            @foreach ($owning as $company)
                                <option value="{{ $company['id'] }}" @selected($chosen === $company['id'])>{{ $company['name'] }}</option>
                            @endforeach
                        </select>
                    </x-slot:picker>
                </x-ui.toolbar>
            </form>
        @endif
        @unless ($abosHead)
        <div data-fit class="flex flex-wrap items-center justify-between gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) px-4"
             style="height: var(--exec-bar)">
                @php($headTag = \App\Core\Support\PageHeading::tag())
                <{{ $headTag }} class="truncate text-lg font-bold text-(--color-ink)">{{ __('executive::links.title') }}</{{ $headTag }}>
            <form method="GET" action="{{ route('executive.links') }}" class="flex flex-wrap items-center gap-2">
                <label for="ln-company" class="text-sm text-(--color-ink-muted)">{{ __('executive::links.company') }}</label>
                <select id="ln-company" name="company" class="h-(--spacing-field-compact) rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 text-sm">
                    {{-- ⛔ কেবল যেখানে জোড়া দেওয়ার চাবি আছে (ec, Executive লাইন-নিরীক্ষা, ১৪ অক্টোবর ২০২৬) --}}
                    @foreach ($owning as $company)
                        <option value="{{ $company['id'] }}" @selected($chosen === $company['id'])>{{ $company['name'] }}</option>
                    @endforeach
                </select>
                <x-ui.button type="submit">{{ __('executive::today.show') }}</x-ui.button>
            </form>
        </div>
        @endunless

        @if (session('saved'))
            <div role="status" class="rounded-(--radius-card) bg-(--color-badge-success-bg) px-4 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif
        <x-ui.errors />

        @unless ($abosHead)
            <p class="text-sm text-(--color-ink-muted)">{{ __('executive::links.explain') }}</p>
        @endunless

        @if ($chosen !== null && count($companies) > 1)
            <form method="POST" action="{{ route('executive.links.store') }}"
                  class="flex flex-wrap items-end gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) px-4 py-3">
                @csrf
                <input type="hidden" name="company_id" value="{{ $chosen }}">
                <div>
                    <label for="ln-party" class="block text-2xs text-(--color-ink-muted)">{{ __('executive::links.party') }}</label>
                    <select id="ln-party" name="party" required class="h-(--spacing-field-compact) rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 text-sm">
                        @foreach ($parties as $type => $list)
                            <optgroup label="{{ __('executive::links.type_'.$type) }}">
                                @foreach ($list as $party)
                                    <option value="{{ $type }}:{{ $party['id'] }}">{{ $party['name'] }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="ln-sister" class="block text-2xs text-(--color-ink-muted)">{{ __('executive::links.is_sister') }}</label>
                    <select id="ln-sister" name="sister_company_id" required class="h-(--spacing-field-compact) rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 text-sm">
                        @foreach ($companies as $company)
                            @if ($company['id'] !== $chosen)
                                <option value="{{ $company['id'] }}">{{ $company['name'] }}</option>
                            @endif
                        @endforeach
                    </select>
                </div>
                <x-ui.button type="submit" tone="primary">{{ __('executive::links.add') }}</x-ui.button>
            </form>
        @endif

        <section class="overflow-x-auto rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
            <table class="ui-grid w-full text-sm">
                <thead>
                    <tr class="text-left text-2xs text-(--color-ink-muted)">
                        <th class="font-semibold">{{ __('executive::links.company') }}</th>
                        <th class="font-semibold">{{ __('executive::links.party') }}</th>
                        <th class="font-semibold">{{ __('executive::links.is_sister') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($links as $link)
                        <tr data-link="{{ $link['id'] }}" class="border-t border-(--color-border)">
                            <td>{{ $link['company'] }}</td>
                            <td>{{ $link['party'] }} <span class="text-2xs text-(--color-ink-muted)">· {{ __('executive::links.type_'.$link['type']) }}</span></td>
                            <td>{{ $link['sister'] }}</td>
                            <td class="text-right">
                                <form method="POST" data-confirm="{{ __('core.sure.remove') }}" action="{{ route('executive.links.destroy', ['link' => $link['id']]) }}">
                                    @csrf
                                    @method('DELETE')
                                    <x-ui.button type="submit">{{ __('executive::links.remove') }}</x-ui.button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-4 py-3 text-(--color-ink-muted)">{{ __('executive::links.none') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
            <x-ui.list-totals :rows="$links" />
            <x-ui.pager :rows="$links" />
        </section>
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
