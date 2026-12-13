{{-- ⭐ প্ল্যাটফর্ম › কোম্পানি › মডিউল ও মেনু — মডিউল › ভাগ › পর্দা (নমুনা ৩)। ⓘ একই চাবি কোম্পানির কন্ট্রোল প্যানেলেও ([[PlatformModules]]) --}}
@php
    $card = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)';
    $canShape = auth()->user()->can('platform.shape');
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('platform.modules') }} — {{ $company->name() }}</x-slot:title>
    @include('platform._nav')

    <div class="mb-2 flex flex-wrap items-center gap-3">
        <a href="{{ route('platform.company.show', $company) }}" class="text-sm text-(--color-ink-muted) underline-offset-2 hover:underline">{{ $company->name() }}</a>
        <span aria-hidden="true" class="text-(--color-ink-muted)">›</span>
        <h1 data-page-title class="text-xl font-semibold">{{ __('platform.modules') }}</h1>
    </div>
    <p class="mb-4 max-w-3xl text-sm text-(--color-ink-muted)">{{ __('platform.modules_note') }}</p>

    <form method="POST" action="{{ route('platform.company.modules.update', $company) }}" data-platform-modules>
        @csrf
        @method('PUT')
        <div class="grid gap-3 lg:grid-cols-2 2xl:grid-cols-3">
            @foreach ($tree as $module)
                @php $screens = collect($module['groups'])->sum(fn ($g) => count($g['items'])); @endphp
                <details class="{{ $card }}" data-module="{{ $module['code'] }}" @if ($module['on'] && ! $module['locked']) open @endif>
                    <summary class="flex cursor-pointer items-center gap-3 px-4 py-3">
                        <input type="checkbox" name="on[]" value="{{ $module['key'] }}" @checked($module['on']) @disabled($module['locked'] || ! $canShape)
                               aria-label="{{ $module['label'] }}" class="size-4 accent-(--color-brand-500)">
                        <span class="font-semibold">{{ $module['label'] }}</span>
                        <span class="ms-auto text-xs text-(--color-ink-muted)">
                            @if ($module['locked']){{ __('platform.locked') }} · @endif{{ __('platform.screens_n', ['n' => $screens]) }}
                        </span>
                    </summary>
                    <div class="border-t border-(--color-border) px-4 py-3">
                        @foreach ($module['groups'] as $group)
                            <fieldset class="mb-3 last:mb-0">
                                <legend class="flex items-center gap-2 text-sm font-medium">
                                    <input type="checkbox" name="on[]" value="{{ $group['key'] }}" @checked($group['on']) @disabled(! $canShape)
                                           aria-label="{{ $group['name'] }}" class="size-4 accent-(--color-brand-500)">
                                    {{ $group['name'] }}
                                </legend>
                                <ul class="ms-6 mt-1 grid gap-1 sm:grid-cols-2">
                                    @foreach ($group['items'] as $item)
                                        <li><label class="flex items-center gap-2 text-sm">
                                            <input type="checkbox" name="on[]" value="{{ $item['key'] }}" @checked($item['on']) @disabled(! $canShape) class="size-4 accent-(--color-brand-500)">
                                            <span>{{ $item['label'] }}</span>
                                        </label></li>
                                    @endforeach
                                </ul>
                            </fieldset>
                        @endforeach
                    </div>
                </details>
            @endforeach
        </div>
        @if ($canShape)
            <div class="sticky bottom-0 mt-4 flex justify-end gap-2 border-t border-(--color-border) bg-(--color-surface-card) py-3">
                <x-ui.button tone="secondary" :href="route('platform.company.show', $company)">{{ __('platform.cancel') }}</x-ui.button>
                <x-ui.button tone="primary" type="submit">{{ __('platform.save') }}</x-ui.button>
            </div>
        @endif
    </form>
</x-layouts.app>
