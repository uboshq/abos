{{--
    ⭐ পয়েন্ট প্রোগ্রাম — CO/মালিক, ২০ ডিসেম্বর ২০২৬ (১৫ ডিসেম্বরের পয়েন্ট-মেম্বারশিপ নমুনার "সেটিং" পর্দা)।
    প্রতিটা ভাগ একটা কার্ড; ঘরগুলো Promotion মডিউলের ঘোষিত সেটিং ([[PromotionPointsController]])।
--}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('promotion::points.title') }}</x-slot:title>

    <form method="POST" action="{{ route('promotion.points.update') }}" data-points-program class="space-y-4">
        @csrf
        @method('PUT')

        <div class="flex flex-wrap items-center gap-3">
            <div class="min-w-0 flex-1">
                <h1 data-page-title class="text-xl font-semibold">{{ __('promotion::points.title') }}</h1>
                <p class="text-sm text-(--color-ink-muted)">{{ __('promotion::points.lead') }}</p>
            </div>
            <x-ui.button type="submit" data-points-save>{{ __('promotion::points.save') }}</x-ui.button>
        </div>

        <x-ui.errors />

        @if (session('saved'))
            <p data-points-saved class="rounded-(--radius-card) border border-(--color-border) bg-(--color-badge-success-bg) p-3 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</p>
        @endif

        @if (session('setting_waits'))
            <ul data-points-waits class="rounded-(--radius-card) border border-(--color-border) bg-(--color-badge-info-bg) p-3 text-sm text-(--color-badge-info-ink)">
                @foreach ((array) session('setting_waits') as $note)
                    <li>{{ $note }}</li>
                @endforeach
            </ul>
        @endif

        @if (collect($sections)->flatten(1)->contains(fn ($f) => ! $f['may']))
            <p data-points-read-only class="text-sm text-(--color-ink-muted)">{{ __('promotion::points.only_super') }}</p>
        @endif

        <div class="grid gap-3 lg:grid-cols-2">
            @foreach ($sections as $section => $fields)
                <section data-points-section="{{ $section }}" class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                    <h2 class="mb-1 text-base font-semibold">{{ __('promotion::points.section.'.$section) }}</h2>
                    @if (\Illuminate\Support\Facades\Lang::has('promotion::points.hint.'.$section))
                        <p class="mb-3 text-xs text-(--color-ink-muted)">{{ __('promotion::points.hint.'.$section) }}</p>
                    @endif
                    <div class="grid gap-3 sm:grid-cols-2">
                        @foreach ($fields as $field)
                            <div @class(['flex flex-col gap-1', 'sm:col-span-2' => $field['type'] === 'json'])>
                                <label for="{{ $field['field'] }}" class="text-sm font-medium">{{ $field['label'] }}</label>
                                @if ($field['type'] === 'boolean')
                                    <input type="checkbox" id="{{ $field['field'] }}" name="settings[{{ $field['key'] }}]" value="1" data-setting="{{ $field['key'] }}"
                                           @checked((bool) $field['value']) @disabled(! $field['may']) class="size-5">
                                @elseif ($field['type'] === 'json')
                                    <input type="hidden" name="categories_sent" value="1">
                                    <div id="{{ $field['field'] }}" data-points-categories class="flex max-h-48 flex-wrap gap-2 overflow-y-auto rounded-(--radius-field) border border-(--color-border) p-2">
                                        @forelse ($categories as $categoryId => $categoryName)
                                            <label class="inline-flex items-center gap-1.5 rounded-full border border-(--color-border) px-2.5 py-1 text-sm has-[:checked]:border-(--color-brand-600) has-[:checked]:font-semibold">
                                                <input type="checkbox" name="settings[{{ $field['key'] }}][]" value="{{ $categoryId }}" @checked(in_array($categoryId, $excluded, true))
                                                       @disabled(! $field['may']) class="size-4">{{ $categoryName }}
                                            </label>
                                        @empty
                                            <span class="text-sm text-(--color-ink-muted)">{{ __('promotion::points.no_categories') }}</span>
                                        @endforelse
                                    </div>
                                @elseif ($field['type'] === 'date')
                                    {{-- ⓘ তারিখ বাংলাদেশের ছাঁদে, ব্রাউজারের লোকেলে নয় ([[x-ui.date]]) --}}
                                    <x-ui.date :id="$field['field']" :name="'settings['.$field['key'].']'" :value="$field['value']" :readonly="! $field['may']" data-setting="{{ $field['key'] }}" />
                                @else
                                    <input id="{{ $field['field'] }}" name="settings[{{ $field['key'] }}]" data-setting="{{ $field['key'] }}" value="{{ $field['value'] }}"
                                           @if (in_array($field['type'], ['integer', 'number'], true)) inputmode="numeric" @endif
                                           @disabled(! $field['may'])
                                           class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-1.5 tabular-nums">
                                @endif
                            </div>
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>
    </form>
</x-layouts.app>
