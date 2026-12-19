{{-- ⭐ কমিশনের হারের এক ঘর ([[commission/plans]]) — সারির নিজের ফর্মে (`terms-{id}`) জমা হয় --}}
@if ($which === 'plan')
    <select name="plan_id" form="terms-{{ $p->id }}" aria-label="{{ __('beauty::commission.f.plan') }} — {{ $p->display_name }}" class="{{ $field }}"><option value="">—</option>@foreach ($planOptions as $id => $name)<option value="{{ $id }}" @selected((int) ($t?->plan_id) === (int) $id)>{{ $name }}</option>@endforeach</select>
@elseif ($which === 'service_percent')
    <input name="service_percent" form="terms-{{ $p->id }}" aria-label="{{ __('beauty::commission.f.service_percent') }} — {{ $p->display_name }}" inputmode="decimal" value="{{ ((array) ($t?->rules ?? []))['service']['value'] ?? '' }}" class="{{ $field }}">
@elseif ($which === 'freelance_percent')
    <input name="freelance_percent" form="terms-{{ $p->id }}" aria-label="{{ __('beauty::commission.f.freelance_percent') }} — {{ $p->display_name }}" inputmode="decimal" value="{{ $t?->freelance_percent }}" class="{{ $field }}" @disabled($p->engagement !== 'freelance')>
@elseif ($which === 'rent_amount')
    <input name="rent_amount" form="terms-{{ $p->id }}" aria-label="{{ __('beauty::commission.f.rent_amount') }} — {{ $p->display_name }}" inputmode="decimal" value="{{ $t?->rent_amount }}" class="{{ $field }}" @disabled($p->engagement !== 'chair_rental')>
@else
    <x-ui.button type="submit" tone="secondary" form="terms-{{ $p->id }}">{{ __('beauty::commission.save') }}</x-ui.button>
@endif
