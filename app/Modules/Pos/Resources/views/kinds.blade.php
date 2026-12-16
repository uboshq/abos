{{--
    ⭐ ব্যবসার ধরন — কোম্পানি › শাখা › কাউন্টার স্তরে কোন ধরন চালু, প্রতিটার বিলের ঘর, আর পণ্যের শ্রেণি → ধরন
    (মালিক, ১৭ ডিসেম্বর ২০২৬; [[BusinessKindController]])। ⓘ উপরের স্তরের সাথে মিললে এই স্তরে কিছু রাখা হয় না।
--}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('pos::kinds.title') }}</x-slot:title>

    <div class="space-y-4" data-business-kinds>
        <div class="flex flex-wrap items-end gap-3">
            <div class="min-w-0 flex-1">
                <h1 data-page-title class="text-xl font-semibold">{{ __('pos::kinds.title') }}</h1>
                <p class="text-sm text-(--color-ink-muted)">{{ __('pos::kinds.lead') }}</p>
            </div>
            {{-- কোন স্তর — কোম্পানি (ফাঁকা), শাখা, কাউন্টার --}}
            <form method="GET" action="{{ route('pos.kinds') }}" class="flex flex-wrap items-end gap-2" data-kinds-scope>
                <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::kinds.branch') }}
                    <select name="branch" class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 font-normal">
                        <option value="">{{ __('pos::kinds.whole_company') }}</option>
                        @foreach ($branches as $b)
                            <option value="{{ $b->id }}" @selected($branch?->id === $b->id)>{{ $b->name() }}</option>
                        @endforeach
                    </select>
                </label>
                @if ($branch !== null)
                    <label class="flex flex-col gap-1 text-sm font-medium">{{ __('pos::kinds.till') }}
                        <select name="till" class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 font-normal">
                            <option value="">{{ __('pos::kinds.whole_branch') }}</option>
                            @foreach ($tills as $t)
                                <option value="{{ $t->id }}" @selected($till?->id === $t->id)>{{ $t->name() }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
                <x-ui.button type="submit">{{ __('pos::kinds.show') }}</x-ui.button>
            </form>
        </div>

        <x-ui.errors />

        <form method="POST" action="{{ route('pos.kinds.update', array_filter(['branch' => $branch?->id, 'till' => $till?->id])) }}" class="space-y-4" data-kinds-form>
            @csrf
            @method('PUT')

            <p class="text-sm" data-kinds-where>
                {{ $till !== null ? __('pos::kinds.at_till', ['till' => $till->name(), 'branch' => $branch->name()])
                    : ($branch !== null ? __('pos::kinds.at_branch', ['branch' => $branch->name()]) : __('pos::kinds.at_company')) }}
                <span class="text-(--color-ink-muted)">· {{ __('pos::kinds.count_on', ['n' => count($on)]) }}</span>
            </p>

            <div class="grid gap-3 lg:grid-cols-2 2xl:grid-cols-3">
                @foreach ($groups as $groupKey => $groupName)
                    @continue(! $kinds->has($groupKey))
                    <section data-kinds-group="{{ $groupKey }}" class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                        <h2 class="mb-2 text-base font-semibold">{{ $groupName }}</h2>
                        <ul class="divide-y divide-(--color-border) text-sm">
                            @foreach ($kinds[$groupKey] as $kind)
                                @php($isOn = in_array($kind->id, $on, true))
                                @php($mine = array_key_exists($kind->id, $own))
                                <li class="py-1.5" data-kind="{{ $kind->key }}">
                                    <label class="flex items-center gap-2">
                                        <input type="checkbox" name="kinds[]" value="{{ $kind->id }}" @checked($isOn) class="size-4">
                                        <span class="font-medium">{{ $kind->name() }}</span>
                                        @if ($branch !== null)
                                            <span class="ms-auto rounded-full px-2 text-2xs font-semibold {{ $mine ? 'bg-(--color-badge-info-bg) text-(--color-badge-info-ink)' : 'text-(--color-ink-muted)' }}">
                                                {{ $mine ? __('pos::kinds.set_here') : __('pos::kinds.from_above') }}
                                            </span>
                                        @endif
                                    </label>
                                    @if ($kind->fields->isNotEmpty())
                                        <details class="ms-6 mt-1 text-xs text-(--color-ink-muted)">
                                            <summary class="cursor-pointer">{{ __('pos::kinds.fields', ['n' => $kind->fields->count()]) }}</summary>
                                            <ul class="mt-1 list-disc ps-4">
                                                @foreach ($kind->fields as $field)
                                                    <li>{{ $field->label() }}@if ($field->unit) ({{ $field->unit }})@endif @if ($field->required)<b class="text-(--color-danger)">*</b>@endif @if ($field->on_receipt) · {{ __('pos::kinds.on_receipt') }}@endif</li>
                                                @endforeach
                                            </ul>
                                        </details>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endforeach
            </div>

            @if ($branch === null)
                <section data-kinds-categories class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                    <h2 class="text-base font-semibold">{{ __('pos::kinds.categories') }}</h2>
                    <p class="mb-3 text-sm text-(--color-ink-muted)">{{ __('pos::kinds.categories_lead') }}</p>
                    @if ($categories->isEmpty())
                        <p class="text-sm text-(--color-ink-muted)">{{ __('pos::kinds.no_categories') }}</p>
                    @else
                        <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                            @foreach ($categories as $category)
                                <label class="flex items-center gap-2 text-sm">
                                    <span class="min-w-0 flex-1 truncate">{{ app()->getLocale() === 'bn' && $category->name_bn ? $category->name_bn : $category->name_en }}</span>
                                    <select name="category_kind[{{ $category->id }}]" class="w-56 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1">
                                        <option value="">{{ __('pos::kinds.plain') }}</option>
                                        @foreach ($allKinds as $kind)
                                            <option value="{{ $kind->id }}" @selected((int) ($categoryKinds[$category->id] ?? 0) === $kind->id)>{{ $kind->name() }}</option>
                                        @endforeach
                                    </select>
                                </label>
                            @endforeach
                        </div>
                    @endif
                </section>
            @endif

            <div class="flex justify-end">
                <x-ui.button type="submit" tone="primary" data-kinds-save>{{ __('pos::kinds.save') }}</x-ui.button>
            </div>
        </form>
    </div>
</x-layouts.app>
