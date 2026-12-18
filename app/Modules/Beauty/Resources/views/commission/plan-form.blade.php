{{-- ⭐ বিউটি কমিশন — এক পরিকল্পনার ফর্ম (নতুন বা বদল); $plan null হলে নতুন --}}
@php
    $r = (array) ($plan?->rules ?? []);
    $field = 'w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2 text-sm';
    $types = ['percent' => __('beauty::commission.type.percent'), 'fixed' => __('beauty::commission.type.fixed')];
    $tiers = collect((array) ($r['tiers'] ?? []))->map(fn ($t) => ($t['from'] ?? '').':'.($t['percent'] ?? ''))->implode("\n");
@endphp
<form method="POST" action="{{ $plan ? route('beauty.commission.plans.update', ['plan' => $plan->id]) : route('beauty.commission.plans.store') }}"
      class="grid gap-3 sm:grid-cols-3" data-commission-plan-form>
    @csrf
    <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::commission.f.name') }}</span><input name="name" required maxlength="120" value="{{ $plan?->name }}" class="{{ $field }}"></label>
    <x-ui.select name="service_type" :label="__('beauty::commission.f.service')" :options="$types" :selected="$r['service']['type'] ?? 'percent'" />
    <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::commission.f.value') }}</span><input name="service_value" inputmode="decimal" value="{{ $r['service']['value'] ?? '' }}" class="{{ $field }}"></label>
    <x-ui.select name="product_type" :label="__('beauty::commission.f.product')" :options="$types" :selected="$r['product']['type'] ?? 'percent'" />
    <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::commission.f.value') }}</span><input name="product_value" inputmode="decimal" value="{{ $r['product']['value'] ?? '' }}" class="{{ $field }}"></label>
    <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::commission.f.rebook_bonus') }}</span><input name="rebook_bonus" inputmode="decimal" value="{{ $r['rebook_bonus'] ?? '' }}" class="{{ $field }}"></label>
    <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::commission.f.target_amount') }}</span><input name="target_amount" inputmode="decimal" value="{{ $r['target']['amount'] ?? '' }}" class="{{ $field }}"></label>
    <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::commission.f.target_bonus') }}</span><input name="target_bonus" inputmode="decimal" value="{{ $r['target']['bonus'] ?? '' }}" class="{{ $field }}"></label>
    <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::commission.f.tiers') }}</span><textarea name="tiers" rows="2" maxlength="500" class="{{ $field }}">{{ $tiers }}</textarea><span class="text-xs text-(--color-ink-muted)">{{ __('beauty::commission.h.tiers') }}</span></label>
    <label class="flex items-center gap-2"><input type="checkbox" name="material_on" value="1" @checked(! empty($r['material']['on']))> <span>{{ __('beauty::commission.f.material') }}</span></label>
    <x-ui.select name="material_mode" :label="__('beauty::commission.f.material_mode')" :selected="$r['material']['mode'] ?? 'recipe'"
        :options="['recipe' => __('beauty::commission.mode.recipe'), 'fixed' => __('beauty::commission.mode.fixed')]" />
    <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::commission.f.value') }}</span><input name="material_value" inputmode="decimal" value="{{ $r['material']['value'] ?? '' }}" class="{{ $field }}"><span class="text-xs text-(--color-ink-muted)">{{ __('beauty::commission.h.material') }}</span></label>
    @if ($plan)
        <label class="flex items-center gap-2"><input type="checkbox" name="active" value="1" @checked($plan->active)> <span>{{ __('beauty::commission.active') }}</span></label>
    @endif
    <div class="sm:col-span-3"><x-ui.button type="submit" tone="primary">{{ __('beauty::commission.save') }}</x-ui.button></div>
</form>
