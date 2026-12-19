{{--
    ⭐ টপ বারে কোম্পানির নাম — ফন্ট আর রং (মালিক, ২০ ডিসেম্বর ২০২৬; ইউনিভার রূপ)।

    উপরে উপরের বারের হুবহু নমুনা — যা বাছেন সাথে সাথে সেখানে। নিচে ফন্টের তালিকা (খোঁজা যায়, প্রতিটা নাম নিজের ফন্টে),
    তারপর বারোটা রং আর নিজের রং।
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
    $fontGroups = \App\Core\Support\BarName::groups();
    // ⓘ নমুনা বারের মতোই — এক কোম্পানি + এক শাখায় বারে শাখা নেই, নমুনাতেও নেই ([[\App\Core\Support\Tenancy]])
    $defaultBranch = \App\Core\Support\Tenancy::singleBranch() ? null : ($branches->firstWhere('is_default', true) ?? $branches->first());
@endphp

<section id="bar-name" data-boxed x-data="barNameSettings" data-font="{{ $barFont }}" data-colour="{{ $barColour }}"
         class="mt-4 scroll-mt-24 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
    <h2 class="font-semibold">{{ __('system_admin::bar_name.title') }}</h2>
    <p class="mb-3 text-sm text-(--color-ink-muted)">{{ __('system_admin::bar_name.note') }}</p>

    {{-- ⓘ উপরের বারের হুবহু নমুনা — ছাপ, নাম, তার ঠিক পরে শাখা, এক লাইনে --}}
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

    <form method="POST" action="{{ route('system_admin.company.bar_name', $company->id) }}" class="mt-4 space-y-4">
        @csrf
        @method('PUT')

        <fieldset>
            <legend class="mb-2 text-sm font-semibold">{{ __('system_admin::bar_name.font') }}</legend>
            <label class="mb-2 block">
                <span class="sr-only">{{ __('system_admin::bar_name.search') }}</span>
                <input type="search" x-model="q" @input="search" placeholder="{{ __('system_admin::bar_name.search') }}"
                       class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface) px-3 py-2 text-sm">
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

                @foreach (['bengali', 'latin'] as $script)
                    @if ($fontGroups[$script] !== [])
                        <p class="px-3 pt-3 pb-1 text-xs font-semibold text-(--color-ink-muted)">{{ __('system_admin::bar_name.'.$script) }}</p>
                        @foreach ($fontGroups[$script] as $font)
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
                    @endif
                @endforeach

                <p x-show="none" class="px-3 py-2 text-sm text-(--color-ink-muted)">{{ __('system_admin::bar_name.none_found') }}</p>
            </div>
            <p class="mt-1 text-xs text-(--color-ink-muted)">{{ __('system_admin::bar_name.licence') }}</p>
        </fieldset>

        <fieldset>
            <legend class="mb-2 text-sm font-semibold">{{ __('system_admin::bar_name.colour') }}</legend>
            <input type="hidden" name="bar_name_colour" x-model="colour" value="{{ $barColour }}">
            <div role="radiogroup" aria-label="{{ __('system_admin::bar_name.colour') }}" class="flex flex-wrap items-center gap-2">
                <button type="button" data-swatch-none data-value="" @click="pickColour"
                        class="min-h-11 rounded-full border border-(--color-border) px-3 text-sm">
                    {{ __('system_admin::bar_name.look_colour') }}
                </button>
                @foreach (\App\Core\Support\BarName::PRESETS as $preset)
                    <button type="button" data-swatch data-value="{{ $preset }}" @click="pickColour" role="radio"
                            aria-checked="{{ $barColour === $preset ? 'true' : 'false' }}" aria-label="{{ $preset }}"></button>
                @endforeach
                <label class="ms-2 inline-flex min-h-11 items-center gap-2 text-sm">
                    <span>{{ __('system_admin::bar_name.custom') }}</span>
                    <input type="color" x-model="custom" @input="customColour" class="h-9 w-12 cursor-pointer rounded border border-(--color-border)">
                </label>
            </div>
        </fieldset>

        <div class="flex justify-end">
            <x-ui.button type="submit">{{ __('system_admin::bar_name.save') }}</x-ui.button>
        </div>
    </form>
</section>
