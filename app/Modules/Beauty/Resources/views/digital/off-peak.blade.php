{{-- Beauty plan row 51 - a branch's off-peak prices for online bookings ([[OffPeakController]]) --}}
@php
    $box = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $max = \App\Modules\Beauty\Services\Digital\LastMinuteOffers::MAX_RULES;
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::menu.off_peak') }}</x-slot:title>
    <x-slot:header>
        <x-ui.page-header :title="__('beauty::menu.off_peak').($branch ? ' · '.$branch->name() : '')" />
    </x-slot:header>
    @if (session('status')) <p class="mb-3 text-sm text-(--color-success)" role="status">{{ session('status') }}</p> @endif
    <x-ui.errors />

    @if ($branches->count() > 1)
        <nav aria-label="{{ __('beauty::booking.off_peak.branch') }}" class="mb-3 flex flex-wrap gap-2 text-sm">
            @foreach ($branches as $b)
                <a href="{{ route('beauty.off_peak', ['branch' => $b->public_id]) }}" @if ($branch && $b->id === $branch->id) aria-current="page" @endif
                   @class(['inline-flex min-h-8 items-center rounded-(--radius-field) border px-2 py-1', 'border-(--color-accent) font-semibold' => $branch && $b->id === $branch->id, 'border-(--color-border)' => ! ($branch && $b->id === $branch->id)])>{{ $b->name() }}</a>
            @endforeach
        </nav>
    @endif

    @if ($profile === null)
        <section data-boxed class="{{ $box }} text-sm" data-no-profile>
            <p>{{ __('beauty::booking.off_peak.no_profile') }}</p>
            @if ($branch)
                <a href="{{ route('beauty.branch.edit', $branch->public_id) }}" class="inline-flex min-h-6 items-center underline">{{ __('beauty::menu.branches') }}</a>
            @endif
        </section>
    @else
        <form method="POST" action="{{ route('beauty.off_peak.update', $branch->public_id) }}" data-off-peak-form>
            @csrf @method('PUT')
            <section data-boxed class="{{ $box }} space-y-3 text-sm">
                <p class="text-(--color-ink-muted)">{{ __('beauty::booking.off_peak.hint') }}</p>
                @for ($i = 0; $i < $max; $i++)
                    <fieldset class="space-y-2 border-t border-(--color-border) pt-3" data-rule="{{ $i }}">
                        <legend class="font-medium">{{ __('beauty::booking.off_peak.rule', ['n' => $i + 1]) }}</legend>
                        <div class="flex flex-wrap gap-2">
                            @for ($d = 0; $d <= 6; $d++)
                                <label class="flex min-h-8 items-center gap-1 rounded-(--radius-field) border border-(--color-border) px-2 py-1">
                                    <input type="checkbox" name="rule[{{ $i }}][days][]" value="{{ $d }}" @checked(in_array($d, (array) old('rule.'.$i.'.days', $rules[$i]['days'] ?? []), false))>
                                    {{ __('beauty::master.day.'.$d) }}
                                </label>
                            @endfor
                        </div>
                        <div class="grid max-w-xl gap-3 sm:grid-cols-3">
                            <x-ui.field type="time" :name="'rule['.$i.'][from]'" :id="'rule-'.$i.'-from'" :error-key="'rule.'.$i.'.from'" :label="__('beauty::booking.off_peak.from')"
                                :value="old('rule.'.$i.'.from', $rules[$i]['from'] ?? '')" class="tabular-nums" />
                            <x-ui.field type="time" :name="'rule['.$i.'][to]'" :id="'rule-'.$i.'-to'" :error-key="'rule.'.$i.'.to'" :label="__('beauty::booking.off_peak.to')"
                                :value="old('rule.'.$i.'.to', $rules[$i]['to'] ?? '')" class="tabular-nums" />
                            <x-ui.field type="number" :name="'rule['.$i.'][percent]'" :id="'rule-'.$i.'-percent'" :error-key="'rule.'.$i.'.percent'" :label="__('beauty::booking.off_peak.percent')"
                                :value="old('rule.'.$i.'.percent', $rules[$i]['percent'] ?? '')" min="0.01" :max="\App\Modules\Beauty\Services\Digital\LastMinuteOffers::MAX_PERCENT" step="0.01" inputmode="decimal" />
                        </div>
                        @error('rule.'.$i)<p role="alert" class="text-(--color-danger)">{{ $message }}</p>@enderror
                    </fieldset>
                @endfor
                <p class="text-(--color-ink-muted)">{{ __('beauty::booking.off_peak.bigger_wins') }}</p>
            </section>
            {{-- the house save bar: cancel puts the saved rules back on screen --}}
            <x-ui.form-actions :cancel="route('beauty.off_peak', ['branch' => $branch->public_id])" :save="__('beauty::booking.off_peak.save')" />
        </form>
    @endif
</x-layouts.app>
