{{-- ⭐ বিউটি ফ্র্যাঞ্চাইজ — নতুন চুক্তি ([[AgreementController::store()]]); সই হয় তথ্যপত্র আর ভাবার দিন পেরিয়ে, চুক্তির পাতায় --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::franchise.new') }}</x-slot:title>
    <x-ui.page-header :title="__('beauty::franchise.new')" :subtitle="__('beauty::franchise.new_hint')" />

    <form method="POST" action="{{ route('beauty.franchise.store') }}" data-boxed data-franchise-form class="grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm sm:grid-cols-3">
        @csrf
        <x-ui.select name="franchisee_company_id" :label="__('beauty::franchise.f.franchisee')" :options="$companies" :selected="old('franchisee_company_id')" placeholder="—" required />
        <x-ui.select name="type" :label="__('beauty::franchise.f.type')" :selected="old('type', 'unit')"
            :options="collect(\App\Modules\Beauty\Models\Franchise\FranchiseAgreement::TYPES)->mapWithKeys(fn ($t) => [$t => __('beauty::franchise.type.'.$t)])->all()" />
        <x-ui.select name="parent_agreement_id" :label="__('beauty::franchise.f.parent')" :options="$parents" :selected="old('parent_agreement_id')" placeholder="—" />
        <x-ui.field name="areas" :label="__('beauty::franchise.f.areas')" :hint="__('beauty::franchise.h.areas')" :value="old('areas')" />
        <label class="flex min-h-(--spacing-touch) items-center gap-2 self-end"><input type="checkbox" name="exclusive" value="1" class="size-4" @checked(old('exclusive'))> {{ __('beauty::franchise.f.exclusive') }}</label>
        <x-ui.field name="initial_fee" inputmode="decimal" :label="__('beauty::franchise.f.initial_fee')" :value="old('initial_fee')" />
        <label for="opening" class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::franchise.f.opening') }}</span><textarea id="opening" name="opening" rows="3" maxlength="500" class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2 text-sm">{{ old('opening') }}</textarea><span class="text-xs text-(--color-ink-muted)">{{ __('beauty::franchise.h.opening') }}</span></label>
        <x-ui.select name="royalty_mode" :label="__('beauty::franchise.f.royalty_mode')" :selected="old('royalty_mode', 'percent')"
            :options="collect(\App\Modules\Beauty\Models\Franchise\FranchiseAgreement::ROYALTY_MODES)->mapWithKeys(fn ($m) => [$m => __('beauty::franchise.mode.'.$m)])->all()" />
        <x-ui.field name="royalty_percent" inputmode="decimal" :label="__('beauty::franchise.f.royalty_percent')" :value="old('royalty_percent')" />
        <x-ui.field name="royalty_fixed" inputmode="decimal" :label="__('beauty::franchise.f.royalty_fixed')" :value="old('royalty_fixed')" />
        <label for="royalty-tiers" class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::franchise.f.royalty_tiers') }}</span><textarea id="royalty-tiers" name="royalty_tiers" rows="3" maxlength="500" class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-3 py-2 text-sm">{{ old('royalty_tiers') }}</textarea><span class="text-xs text-(--color-ink-muted)">{{ __('beauty::franchise.h.tiers') }}</span></label>
        <x-ui.field name="royalty_minimum" inputmode="decimal" :label="__('beauty::franchise.f.royalty_minimum')" :value="old('royalty_minimum')" />
        <x-ui.field name="marketing_percent" inputmode="decimal" :label="__('beauty::franchise.f.marketing_percent')" :value="old('marketing_percent')" />
        <x-ui.field name="master_share_percent" inputmode="decimal" :label="__('beauty::franchise.f.master_share_percent')" :hint="__('beauty::franchise.h.master_share')" :value="old('master_share_percent')" />
        <x-ui.field name="management_fee_percent" inputmode="decimal" :label="__('beauty::franchise.f.management_fee_percent')" :value="old('management_fee_percent')" />
        <x-ui.field name="profit_share_percent" inputmode="decimal" :label="__('beauty::franchise.f.profit_share_percent')" :value="old('profit_share_percent')" />
        <x-ui.field name="redemption_percent" inputmode="decimal" :label="__('beauty::franchise.f.redemption_percent')" :hint="__('beauty::franchise.h.redemption')" :value="old('redemption_percent')" />
        <label class="flex min-h-(--spacing-touch) items-center gap-2 self-end"><input type="checkbox" name="abroad" value="1" class="size-4" @checked(old('abroad'))> {{ __('beauty::franchise.f.abroad') }}</label>
        <x-ui.select name="price_mode" :label="__('beauty::franchise.f.price_mode')" :selected="old('price_mode', 'suggested')" :options="['suggested' => __('beauty::franchise.price.suggested'), 'max' => __('beauty::franchise.price.max')]" />
        <x-ui.select name="data_sharing" :label="__('beauty::franchise.f.data_sharing')" :selected="old('data_sharing', 'none')" :options="['none' => __('beauty::franchise.share.none'), 'brand_profile' => __('beauty::franchise.share.brand_profile')]" />
        <x-ui.select name="exit_data" :label="__('beauty::franchise.f.exit_data')" :selected="old('exit_data', 'franchisee')" :options="['franchisee' => __('beauty::franchise.exit.franchisee'), 'franchisor' => __('beauty::franchise.exit.franchisor')]" />
        <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::franchise.f.starts_on') }}</span><x-ui.date name="starts_on" :value="old('starts_on', today()->toDateString())" required /></label>
        <label class="flex flex-col gap-1"><span class="font-medium">{{ __('beauty::franchise.f.ends_on') }}</span><x-ui.date name="ends_on" :value="old('ends_on')" /></label>
        <x-ui.field name="renewal_terms" :label="__('beauty::franchise.f.renewal_terms')" :value="old('renewal_terms')" />
        <x-ui.form-actions class="sm:col-span-3" :cancel="route('beauty.franchise.index')" :save="__('beauty::franchise.save')" />
    </form>
</x-layouts.app>
