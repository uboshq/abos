{{-- ⭐ বিউটি কমিশন — পরিকল্পনা আর প্রত্যেকের হার ([[CommissionController::plans()]]); ধরন (কর্মচারী/চেয়ার-ভাড়া/ফ্রিল্যান্স) কর্মীর পাতায় --}}
@php
    $box = 'mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm';
    $field = 'w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-sm';
    $planOptions = $plans->where('active', true)->mapWithKeys(fn ($p) => [$p->id => $p->name])->all();
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::commission.plans_title') }}</x-slot:title>
    <x-ui.page-header :title="__('beauty::commission.plans_title')" />
    <x-ui.errors />

    @foreach ($plans as $plan)
        <section data-boxed data-commission-plan class="{{ $box }}">
            <h2 class="mb-2 font-semibold">{{ $plan->name }} @unless ($plan->active)<x-ui.badge tone="draft">{{ __('beauty::commission.active') }} ✗</x-ui.badge>@endunless</h2>
            @include('beauty::commission.plan-form', ['plan' => $plan])
        </section>
    @endforeach

    <section data-boxed data-commission-plan-new class="{{ $box }}">
        <h2 class="mb-2 font-semibold">{{ __('beauty::commission.new_plan') }}</h2>
        @include('beauty::commission.plan-form', ['plan' => null])
    </section>

    <section data-boxed data-commission-terms class="{{ $box }}">
        <h2 class="mb-2 font-semibold">{{ __('beauty::commission.person_rates') }}</h2>
        @foreach ($people as $p)
            <form method="POST" action="{{ route('beauty.commission.terms') }}" id="terms-{{ $p->id }}">@csrf<input type="hidden" name="professional_id" value="{{ $p->id }}"></form>
        @endforeach
        <table class="ui-list w-full">
            <thead><tr>
                <th>{{ __('beauty::commission.f.professional') }}</th><th>{{ __('beauty::commission.f.engagement') }}</th><th>{{ __('beauty::commission.f.plan') }}</th>
                <th>{{ __('beauty::commission.f.service_percent') }}</th><th>{{ __('beauty::commission.f.freelance_percent') }}</th><th>{{ __('beauty::commission.f.rent_amount') }}</th><th></th>
            </tr></thead>
            <tbody>
                @foreach ($people as $p)
                    @php($t = $terms[$p->id] ?? null)
                    <tr data-commission-person="{{ $p->id }}">
                        <td>{{ $p->display_name }}</td>
                        <td>{{ __('beauty::commission.engagement.'.($p->engagement ?? 'staff')) }}</td>
                        <td><select name="plan_id" form="terms-{{ $p->id }}" aria-label="{{ __('beauty::commission.f.plan') }} — {{ $p->display_name }}" class="{{ $field }}"><option value="">—</option>@foreach ($planOptions as $id => $name)<option value="{{ $id }}" @selected((int) ($t?->plan_id) === (int) $id)>{{ $name }}</option>@endforeach</select></td>
                        <td><input name="service_percent" form="terms-{{ $p->id }}" aria-label="{{ __('beauty::commission.f.service_percent') }} — {{ $p->display_name }}" inputmode="decimal" value="{{ ((array) ($t?->rules ?? []))['service']['value'] ?? '' }}" class="{{ $field }}"></td>
                        <td><input name="freelance_percent" form="terms-{{ $p->id }}" aria-label="{{ __('beauty::commission.f.freelance_percent') }} — {{ $p->display_name }}" inputmode="decimal" value="{{ $t?->freelance_percent }}" class="{{ $field }}" @disabled($p->engagement !== 'freelance')></td>
                        <td><input name="rent_amount" form="terms-{{ $p->id }}" aria-label="{{ __('beauty::commission.f.rent_amount') }} — {{ $p->display_name }}" inputmode="decimal" value="{{ $t?->rent_amount }}" class="{{ $field }}" @disabled($p->engagement !== 'chair_rental')></td>
                        <td><x-ui.button type="submit" tone="secondary" form="terms-{{ $p->id }}">{{ __('beauty::commission.save') }}</x-ui.button></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>
</x-layouts.app>
