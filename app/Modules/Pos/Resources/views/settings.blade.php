{{--
    ⭐ রিটেইল সেটিং — মালিক, ১২ ডিসেম্বর ২০২৬ (নমুনা ২, পর্দা ৬: প্রিন্টার, রসিদের মাপ, ড্রয়ার, ওজনের মেশিন)।
    প্রতিটা যন্ত্র একটা কার্ড; ঘরগুলো POS মডিউলের ঘোষিত সেটিং ([[RetailSettingsController]])। তৈরি হয়নি এমন যন্ত্র কেবল নাম আর "আসছে"।
--}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('pos::settings.page.title') }}</x-slot:title>

    <form method="POST" action="{{ route('pos.settings.update') }}" data-retail-settings class="space-y-4">
        @csrf
        @method('PUT')

        <div class="flex flex-wrap items-center gap-3">
            <div class="min-w-0 flex-1">
                <h1 data-page-title class="text-xl font-semibold">{{ __('pos::settings.page.title') }}</h1>
                <p class="text-sm text-(--color-ink-muted)">{{ __('pos::settings.page.lead') }}</p>
            </div>
            <x-ui.button type="submit" data-retail-settings-save>{{ __('pos::settings.page.save') }}</x-ui.button>
        </div>

        <x-ui.errors />

        @if (session('setting_waits'))
            <ul data-retail-settings-waits class="rounded-(--radius-card) border border-(--color-border) bg-(--color-badge-info-bg) p-3 text-sm text-(--color-badge-info-ink)">
                @foreach ((array) session('setting_waits') as $note)
                    <li>{{ $note }}</li>
                @endforeach
            </ul>
        @endif

        <div class="grid gap-3 lg:grid-cols-2">
            @foreach ($sections as $section => $fields)
                <section data-retail-settings-section="{{ $section }}" class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                    <h2 class="mb-3 text-base font-semibold">{{ __('pos::settings.page.section.'.$section) }}</h2>
                    <div class="grid gap-3 sm:grid-cols-2">
                        @foreach ($fields as $field)
                            <div class="flex flex-col gap-1">
                                <label for="{{ $field['field'] }}" class="text-sm font-medium">{{ $field['label'] }}</label>
                                @if ($field['type'] === 'boolean')
                                    {{-- ⓘ টিক না দিলে ব্রাউজার কিছুই পাঠায় না — সেটাই "না" ([[SettingsWriter]]) --}}
                                    <input type="checkbox" id="{{ $field['field'] }}" name="settings[{{ $field['key'] }}]" value="1"
                                           data-setting="{{ $field['key'] }}" @checked((bool) $field['value']) class="size-5">
                                @elseif ($field['options'] !== null)
                                    <select id="{{ $field['field'] }}" name="settings[{{ $field['key'] }}]" data-setting="{{ $field['key'] }}"
                                            class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5">
                                        @foreach ($field['options'] as $value => $name)
                                            <option value="{{ $value }}" @selected((string) $field['value'] === (string) $value)>{{ $name }}</option>
                                        @endforeach
                                    </select>
                                @elseif ($field['key'] === 'pos.bar.colour')
                                    {{-- ⭐ দুই বোতাম পাশাপাশি — "কাউন্টারের রং" চাপলে বড় পপআপে "চেহারার মতো" আর সব কড়া রং; "অন্য রং" = যেকোনো রং
                                         (মালিক, ১৮ ডিসেম্বর ২০২৬: "পর্দা দখল না করে পপআপে"); পপআপ ব্রাউজারের নিজের popover — কোনো JS নেই --}}
                                    @php($barNow = (string) $field['value'])
                                    <div class="flex flex-wrap items-center gap-2" data-pos-bar-field>
                                        <button type="button" popovertarget="pos-bar-pop" id="{{ $field['field'] }}"
                                                class="inline-flex items-center gap-2 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 text-sm font-medium hover:bg-(--color-surface-hover)">
                                            <span class="inline-block size-5 rounded border border-(--color-border)" @if (str_starts_with($barNow, '#')) style="background: {{ $barNow }}" @endif></span>
                                            {{ str_starts_with($barNow, '#') ? __('pos::settings.bar_btn') : __('pos::settings.bar_look') }}
                                        </button>
                                        <button type="button" popovertarget="pos-bar-any"
                                                class="inline-flex items-center gap-2 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 text-sm font-medium hover:bg-(--color-surface-hover)">
                                            <span class="inline-block size-5 rounded" style="background: conic-gradient(red, yellow, lime, aqua, blue, magenta, red)"></span>
                                            {{ __('pos::settings.bar_any') }}
                                        </button>
                                        {{-- ⭐ "অন্য রং" — নিজেদের বড় পপআপ, মাঝখানে: পুরো রংচক্র ৩৬ × ৯, আর রঙের কোড লিখে দেওয়ার ঘর --}}
                                        <div id="pos-bar-any" popover class="m-auto w-[min(96vw,1100px)] rounded-2xl border border-(--color-border) bg-(--color-surface-card) p-5 shadow-2xl backdrop:bg-black/40">
                                            <div class="mb-4 flex items-center justify-between gap-3">
                                                <h3 class="text-lg font-semibold">{{ __('pos::settings.bar_any') }}</h3>
                                                <button type="button" popovertarget="pos-bar-any" popovertargetaction="hide"
                                                        class="rounded-(--radius-field) bg-(--color-brand-600) px-4 py-1.5 text-sm font-semibold text-(--color-on-brand,white)">{{ __('pos::settings.bar_done') }}</button>
                                            </div>
                                            <div class="grid gap-1" style="grid-template-columns: repeat(36, minmax(0, 1fr))" role="radiogroup" aria-label="{{ __('pos::settings.bar_any') }}">
                                                @foreach ($allColours as $colourRow)
                                                    @foreach ($colourRow as $anyColour)
                                                        <label class="aspect-square cursor-pointer rounded-sm ring-offset-1 hover:scale-125 has-[:checked]:ring-2 has-[:checked]:ring-(--color-ink)" title="{{ $anyColour }}" style="background: {{ $anyColour }}">
                                                            <input type="radio" name="settings[{{ $field['key'] }}]" value="{{ $anyColour }}" @checked($barNow === $anyColour) class="sr-only" aria-label="{{ $anyColour }}">
                                                        </label>
                                                    @endforeach
                                                @endforeach
                                            </div>
                                            {{-- ⭐ হাতে বাছা — ব্রাউজারের রং-বাক্স, সারির রংগুলোর নিচে (মালিক, ১৮ ডিসেম্বর ২০২৬: "হাতে যাতে বাছা যায়") --}}
                                            <div class="mt-4 flex flex-wrap items-center gap-6">
                                            <label class="inline-flex cursor-pointer items-center gap-2 text-sm">
                                                {{ __('pos::settings.bar_pick') }}
                                                <input type="color" name="bar_pick" value="{{ str_starts_with($barNow, '#') ? $barNow : $strongColours[0] }}" class="h-10 w-20 cursor-pointer rounded border border-(--color-border)">
                                            </label>
                                            <input type="hidden" name="bar_pick_was" value="{{ str_starts_with($barNow, '#') ? $barNow : $strongColours[0] }}">
                                            <label class="inline-flex items-center gap-2 text-sm">
                                                {{ __('pos::settings.bar_code') }}
                                                <input type="text" name="bar_custom" maxlength="7" pattern="#?[0-9a-fA-F]{6}" placeholder="{{ __('pos::settings.bar_code_eg') }}"
                                                       class="w-28 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 font-mono">
                                            </label>
                                            </div>
                                        </div>
                                        <div id="pos-bar-pop" popover class="m-auto w-[min(92vw,760px)] rounded-2xl border border-(--color-border) bg-(--color-surface-card) p-5 shadow-2xl backdrop:bg-black/40">
                                            <div class="mb-4 flex items-center justify-between gap-3">
                                                <h3 class="text-lg font-semibold">{{ $field['label'] }}</h3>
                                                <button type="button" popovertarget="pos-bar-pop" popovertargetaction="hide"
                                                        class="rounded-(--radius-field) bg-(--color-brand-600) px-4 py-1.5 text-sm font-semibold text-(--color-on-brand,white)">{{ __('pos::settings.bar_done') }}</button>
                                            </div>
                                            <div class="flex flex-wrap items-center gap-2.5" role="radiogroup" aria-label="{{ $field['label'] }}">
                                                <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-full border border-(--color-border) px-3 py-1.5 text-sm has-[:checked]:border-(--color-brand-600) has-[:checked]:font-semibold">
                                                    <input type="radio" name="settings[{{ $field['key'] }}]" value="look" @checked($barNow === 'look' || $barNow === '') class="size-4">{{ __('pos::settings.bar_look') }}
                                                </label>
                                                @foreach ($strongColours as $strongColour)
                                                    <label class="relative inline-grid size-11 cursor-pointer place-items-center rounded-lg ring-offset-2 hover:scale-110 has-[:checked]:ring-4 has-[:checked]:ring-(--color-ink)" title="{{ $strongColour }}" style="background: {{ $strongColour }}">
                                                        <input type="radio" name="settings[{{ $field['key'] }}]" value="{{ $strongColour }}" @checked($barNow === $strongColour) class="sr-only" aria-label="{{ $strongColour }}">
                                                    </label>
                                                @endforeach
                                                @if (str_starts_with($barNow, '#') && ! in_array($barNow, $strongColours, true))
                                                    <input type="radio" name="settings[{{ $field['key'] }}]" value="{{ $barNow }}" checked class="sr-only" aria-hidden="true">
                                                @endif
                                            </div>
                                            <p class="mt-4 text-xs text-(--color-ink-muted)">{{ __('pos::settings.bar_hint') }}</p>
                                        </div>
                                    </div>
                                @else
                                    <input id="{{ $field['field'] }}" name="settings[{{ $field['key'] }}]" data-setting="{{ $field['key'] }}"
                                           value="{{ $field['value'] }}" @if (in_array($field['type'], ['integer', 'number'], true)) inputmode="numeric" @endif
                                           class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 tabular-nums">
                                @endif
                            </div>
                        @endforeach
                    </div>
                    @if ($section === 'receipt')
                        <p class="mt-3 text-xs text-(--color-ink-muted)">{{ __('pos::settings.page.scanner') }}</p>
                    @endif
                    @if ($section === 'display')
                        {{-- ⓘ দ্বিতীয় মনিটর/ট্যাব/টিভিতে এই ঠিকানা — একই লগইনে খুললে এই কাউন্টারের বিল দেখায় --}}
                        <p class="mt-3 text-sm">
                            <a href="{{ route('pos.display') }}" target="_blank" rel="noopener" data-retail-display-open
                               class="font-medium text-(--color-link) underline">{{ __('pos::settings.page.display_open') }}</a>
                            <span class="block text-xs text-(--color-ink-muted)">{{ __('pos::settings.page.display_how') }}</span>
                        </p>
                    @endif
                </section>
            @endforeach

            <section data-retail-settings-section="more" class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 class="mb-3 text-base font-semibold">{{ __('pos::settings.page.section.more') }}</h2>
                <ul class="divide-y divide-dashed divide-(--color-border) text-sm">
                    @foreach ($planned as $device)
                        <li data-retail-settings-planned="{{ $device }}" class="flex items-center gap-2 py-1.5">
                            <span class="text-(--color-ink-muted)">{{ __('pos::settings.page.planned.'.$device) }}</span>
                            <span class="ms-auto rounded-full bg-(--color-badge-info-bg) px-2 text-2xs font-semibold text-(--color-badge-info-ink)">{{ __('pos::settings.page.coming') }}</span>
                        </li>
                    @endforeach
                </ul>
            </section>
        </div>
    </form>
</x-layouts.app>
