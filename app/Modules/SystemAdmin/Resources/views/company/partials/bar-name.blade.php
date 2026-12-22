{{--
    ⭐ টপ বারে কোম্পানির নাম — ফন্ট আর রং (মালিক, ২০ ডিসেম্বর ২০২৬; ইউনিভার রূপ)।

    উপরে উপরের বারের হুবহু নমুনা — আটকানো, নিচে নেমে বাছলেও চোখের সামনে; যা বাছেন সাথে সাথে সেখানে আর আসল বারে।
    বাঁয়ে ফন্টের তালিকা (খোঁজা যায়, দল ধরে, প্রতিটা নাম নিজের ফন্টে); ডানে (ছোট পর্দায় নিচে) চার দলের রং, নিজের রং
    (রঙের ফিতে + উজ্জ্বলতার বাক্স + hex, পপআপ নয়), আর ছবি থেকে রং (ছবি এই পাতাতেই, কোথাও যায় না)।
    মালিক, ২০ ডিসেম্বর ২০২৬ (দ্বিতীয় ধাপ)।
    ⓘ যুক্তি [[bar-name.js]] barNameSettings-এ (CSP-র Alpine)। ফন্টের নমুনা আর রঙের ঘরের রং পাতার <style @nonce>-এ
      ([[BarName::sampleRules()]]) — এখানে রং বা inline style নেই।
    ⓘ সেটিং কোম্পানির ([[BarName::FONT]], [[BarName::COLOUR]]) — শাখা ধরে নয়।
--}}
@push('page-css')
    <style @nonce>{!! \App\Core\Support\BarName::sampleRules() !!}</style>
@endpush

@php
    $barFont = (string) ($barName['font'] ?? '');
    $barColour = (string) ($barName['colour'] ?? '');
    $branchColour = \App\Core\Support\BarName::branchColour((string) ($barName['branch'] ?? ''));
    $fontGroups = \App\Core\Support\BarName::groups();
    // ⓘ নমুনা বারের মতোই — এক কোম্পানি + এক শাখায় বারে শাখা নেই, নমুনাতেও নেই ([[\App\Core\Support\Tenancy]])
    $defaultBranch = \App\Core\Support\Tenancy::singleBranch() ? null : ($branches->firstWhere('is_default', true) ?? $branches->first());
@endphp

<section id="bar-name" data-boxed x-data="barNameSettings" data-font="{{ $barFont }}" data-colour="{{ $barColour }}" data-branch-colour="{{ $branchColour }}" @paste="paste"
         class="mt-4 scroll-mt-24 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
    <h2 class="font-semibold">{{ __('system_admin::bar_name.title') }}</h2>
    <p class="mb-3 text-sm text-(--color-ink-muted)">{{ __('system_admin::bar_name.note') }}</p>

    {{-- ⓘ উপরের বারের হুবহু নমুনা — ছাপ, নাম, তার ঠিক পরে শাখা, এক লাইনে; অংশটা জুড়ে উপরে আটকে থাকে --}}
    <div data-bar-sticky>
        <p class="mb-1 text-xs font-semibold text-(--color-ink-muted)">{{ __('system_admin::bar_name.preview') }}</p>
        <div data-bar-preview x-ref="preview" aria-hidden="true">
            @if ($logoUrl = $company->logoUrl())
                <img src="{{ $logoUrl }}" alt="" class="h-10 w-auto max-w-32 shrink-0 object-contain">
            @else
                <span data-preview-mark>{{ mb_substr($company->name(), 0, 1) }}</span>
            @endif
            <span data-preview-text>
                <span data-preview-name x-ref="previewName">{{ $company->name() }}</span>
                @if ($defaultBranch)
                    <span data-preview-branch>{{ $defaultBranch->name() }}</span>
                @endif
            </span>
        </div>
        <p x-show="lowContrast" x-cloak role="status" class="mt-1 text-xs font-semibold text-(--color-warning-ink)">
            {{ __('system_admin::bar_name.low_contrast') }}
        </p>
    </div>

    <form method="POST" action="{{ route('system_admin.company.bar_name', $company->id) }}" class="mt-4 space-y-4">
        @csrf
        @method('PUT')

        <div class="grid gap-6 lg:grid-cols-2">
            <fieldset class="min-w-0">
                <legend class="mb-2 text-sm font-semibold">{{ __('system_admin::bar_name.font') }}</legend>
                <label class="mb-2 block">
                    <span class="sr-only">{{ __('system_admin::bar_name.search') }}</span>
                    <input type="search" x-model="q" @input="search" placeholder="{{ __('system_admin::bar_name.search') }}"
                           class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2 text-sm">
                </label>

                <div data-bar-fonts role="radiogroup" aria-label="{{ __('system_admin::bar_name.font') }}"
                     class="relative rounded-(--radius-field) border border-(--color-border) p-1">
                    <label class="relative" data-font-row data-value="" data-name="" data-on="{{ $barFont === '' ? 'true' : 'false' }}">
                        <span class="flex items-center gap-2">
                            <input type="radio" name="bar_name_font" value="" @change="pickFont" class="sr-only" @checked($barFont === '')>
                            <span data-font-sample>{{ $company->name() }}</span>
                        </span>
                        <span class="shrink-0 text-xs text-(--color-ink-muted)">{{ __('system_admin::bar_name.look_font') }}</span>
                    </label>

                    @foreach ($fontGroups as $group => $fonts)
                        @if ($fonts !== [])
                            <div data-font-group="{{ $group }}">
                                <p class="px-3 pt-3 pb-1 text-xs font-semibold text-(--color-ink-muted)">
                                    {{ __('system_admin::bar_name.'.$group) }} · {{ count($fonts) }}
                                </p>
                                @foreach ($fonts as $font)
                                    <label class="relative" data-font-row data-value="{{ $font['id'] }}" data-name="{{ $font['family'] }}"
                                           data-family="{{ $font['alias'] }}" data-stack="{{ $font['stack'] }}"
                                           data-on="{{ $barFont === $font['id'] ? 'true' : 'false' }}">
                                        <span class="flex min-w-0 items-center gap-2">
                                            <input type="radio" name="bar_name_font" value="{{ $font['id'] }}" @change="pickFont" class="sr-only"
                                                   @checked($barFont === $font['id'])>
                                            <span data-font-sample>{{ $company->name() }}</span>
                                        </span>
                                        <span class="shrink-0 text-xs text-(--color-ink-muted)">{{ $font['family'] }}</span>
                                    </label>
                                @endforeach
                            </div>
                        @endif
                    @endforeach

                    <p x-show="none" class="px-3 py-2 text-sm text-(--color-ink-muted)">{{ __('system_admin::bar_name.none_found') }}</p>
                </div>
                <p class="mt-1 text-xs text-(--color-ink-muted)">{{ __('system_admin::bar_name.licence') }}</p>
            </fieldset>

            <fieldset class="min-w-0 space-y-3">
                <legend class="mb-2 text-sm font-semibold">{{ __('system_admin::bar_name.colour') }}</legend>
                <input type="hidden" name="bar_name_colour" x-model="colour" value="{{ $barColour }}">

                <div role="radiogroup" aria-label="{{ __('system_admin::bar_name.colour') }}" class="space-y-3">
                    <button type="button" data-swatch-none data-value="" @click="pickColour" role="radio"
                            aria-checked="{{ $barColour === '' ? 'true' : 'false' }}"
                            class="min-h-11 rounded-full border border-(--color-border) px-3 text-sm">
                        {{ __('system_admin::bar_name.look_colour') }}
                    </button>
                    @foreach (\App\Core\Support\BarName::COLOURS as $group => $colours)
                        <div>
                            <p class="mb-1 text-xs font-semibold text-(--color-ink-muted)">{{ __('system_admin::bar_name.colours_'.$group) }}</p>
                            <div class="flex flex-wrap gap-2">
                                @foreach ($colours as $swatch)
                                    <button type="button" data-swatch data-value="{{ $swatch }}" @click="pickColour" role="radio"
                                            aria-checked="{{ $barColour === $swatch ? 'true' : 'false' }}"
                                            aria-label="{{ \App\Core\Support\BarName::swatchLabel($swatch) }}"
                                            title="{{ \App\Core\Support\BarName::swatchLabel($swatch) }}"></button>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>

                {{-- ⭐ শাখার রং — বারে শাখার পিলের লেখা আর দাগ; নামের রঙের একই ঘরগুলো (ধাতব বাদে), খালি = সাদা (মালিক, ২০ ডিসেম্বর ২০২৬) --}}
                <div data-branch-colours class="space-y-2">
                    <p class="text-xs font-semibold text-(--color-ink-muted)">{{ __('system_admin::bar_name.branch_colour') }}
                        <span class="font-normal">— {{ __('system_admin::bar_name.branch_colour_note') }}</span></p>
                    <input type="hidden" name="bar_branch_colour" x-model="branchColour" value="{{ $branchColour }}">
                    <div role="radiogroup" aria-label="{{ __('system_admin::bar_name.branch_colour') }}" class="flex flex-wrap gap-2">
                        <button type="button" data-branch-swatch-none data-value="" @click="pickBranchColour" role="radio"
                                aria-checked="{{ $branchColour === '' ? 'true' : 'false' }}"
                                class="min-h-11 rounded-full border border-(--color-border) px-3 text-sm">{{ __('system_admin::bar_name.branch_white') }}</button>
                        @foreach (['strong', 'light', 'neutral'] as $group)
                            @foreach (\App\Core\Support\BarName::COLOURS[$group] as $swatch)
                                <button type="button" data-branch-swatch data-value="{{ $swatch }}" @click="pickBranchColour" role="radio"
                                        aria-checked="{{ $branchColour === $swatch ? 'true' : 'false' }}" aria-label="{{ $swatch }}" title="{{ $swatch }}"></button>
                            @endforeach
                        @endforeach
                    </div>
                </div>

                {{-- ⓘ নিজের রং — এখানেই খোলা, নমুনা ঢাকে না: উজ্জ্বলতার বাক্স (চাপুন বা টানুন, তীর-চাবি), রঙের ফিতে, hex --}}
                <div data-picker class="space-y-2">
                    <p class="text-xs font-semibold text-(--color-ink-muted)">{{ __('system_admin::bar_name.custom') }}</p>
                    <div x-ref="sv" data-picker-sv tabindex="0" role="slider" aria-valuemin="0" aria-valuemax="100"
                         aria-label="{{ __('system_admin::bar_name.custom_box') }}" x-bind:aria-valuetext="hexField"
                         @pointerdown="svDown" @pointermove="svMove" @pointerup="svUp" @pointercancel="svUp" @keydown="svKey">
                        <span data-picker-knob></span>
                    </div>
                    <label class="block">
                        <span class="sr-only">{{ __('system_admin::bar_name.custom_hue') }}</span>
                        <input type="range" min="0" max="360" step="1" x-model="hue" @input="hueInput" data-picker-hue>
                    </label>
                    <label class="flex flex-wrap items-center gap-2 text-sm">
                        <span>{{ __('system_admin::bar_name.hex') }}</span>
                        <input type="text" x-model="hexField" @input="hexInput" maxlength="7" spellcheck="false" autocomplete="off"
                               x-bind:aria-invalid="hexBad" inputmode="text"
                               class="w-28 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 font-mono text-sm">
                        <span x-show="hexBad" x-cloak class="text-xs text-(--color-danger)">{{ __('system_admin::bar_name.bad_colour') }}</span>
                    </label>
                </div>

                {{-- ⓘ ছবি থেকে রং — ছবিটা কেবল এই পাতায় আঁকা হয়, পাঠানো বা রাখা হয় না (ঘরের name নেই, ফর্মের সাথে যায় না) --}}
                <div data-photo-pick class="space-y-2">
                    <p class="text-xs font-semibold text-(--color-ink-muted)">{{ __('system_admin::bar_name.photo') }}</p>
                    <div class="flex flex-wrap items-center gap-2">
                        <label class="inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-full border border-(--color-border) px-3 text-sm">
                            <span>{{ __('system_admin::bar_name.photo_choose') }}</span>
                            <input type="file" accept="image/*" @change="photoFile" class="sr-only">
                        </label>
                        <button type="button" x-show="canDrop" x-cloak @click="eyeDrop"
                                class="inline-flex min-h-11 items-center gap-2 rounded-full border border-(--color-border) px-3 text-sm">
                            {{ __('system_admin::bar_name.eyedropper') }}
                        </button>
                        <button type="button" x-show="photo" x-cloak @click="clearPhoto"
                                class="min-h-11 rounded-full px-3 text-sm text-(--color-ink-muted)">
                            {{ __('system_admin::bar_name.photo_clear') }}
                        </button>
                    </div>
                    <p class="text-xs text-(--color-ink-muted)">{{ __('system_admin::bar_name.photo_note') }}</p>
                    <div x-show="photo" x-cloak data-photo-box>
                        <canvas x-ref="photo" data-photo aria-label="{{ __('system_admin::bar_name.photo_canvas') }}"
                                @pointerdown="photoDown" @pointermove="photoMove" @pointerup="photoUp" @pointercancel="photoUp"></canvas>
                        <canvas x-ref="lens" data-photo-lens width="88" height="88" aria-hidden="true"></canvas>
                    </div>
                </div>
            </fieldset>
        </div>

        <div class="flex justify-end">
            <x-ui.button type="submit">{{ __('system_admin::bar_name.save') }}</x-ui.button>
        </div>
    </form>
</section>
