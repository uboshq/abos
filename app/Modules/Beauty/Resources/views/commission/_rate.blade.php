{{-- ⭐ কমিশনের হারের এক ঘর ([[commission/plans]]) — সারির নিজের ফর্মে (`terms-{id}`) জমা হয়; লেবেল পর্দায় কলামের মাথা, স্ক্রিন রিডারে ঘরের নিজের --}}
@if ($which === 'plan')
    <div class="[&_label]:sr-only">
        <x-ui.select :id="'plan-'.$p->id" name="plan_id" :form="'terms-'.$p->id" :options="$planOptions" :selected="$t?->plan_id" placeholder="—" :label="__('beauty::commission.f.plan').' — '.$p->display_name" />
    </div>
@elseif ($which === 'service_percent')
    <div class="[&_label]:sr-only">
        <x-ui.field :id="'service-'.$p->id" name="service_percent" :form="'terms-'.$p->id" inputmode="decimal" numeric :value="((array) ($t?->rules ?? []))['service']['value'] ?? ''" :label="__('beauty::commission.f.service_percent').' — '.$p->display_name" />
    </div>
@elseif ($which === 'freelance_percent')
    <div class="[&_label]:sr-only">
        <x-ui.field :id="'freelance-'.$p->id" name="freelance_percent" :form="'terms-'.$p->id" inputmode="decimal" numeric :value="$t?->freelance_percent" :disabled="$p->engagement !== 'freelance'" :label="__('beauty::commission.f.freelance_percent').' — '.$p->display_name" />
    </div>
@elseif ($which === 'rent_amount')
    <div class="[&_label]:sr-only">
        <x-ui.field :id="'rent-'.$p->id" name="rent_amount" :form="'terms-'.$p->id" inputmode="decimal" numeric :value="$t?->rent_amount" :disabled="$p->engagement !== 'chair_rental'" :label="__('beauty::commission.f.rent_amount').' — '.$p->display_name" />
    </div>
@else
    <x-ui.button type="submit" tone="secondary" form="terms-{{ $p->id }}">{{ __('beauty::commission.save') }}</x-ui.button>
@endif
