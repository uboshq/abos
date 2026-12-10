{{--
    ⭐ বিক্রয় দল — নতুন সদস্য বা বদল (সেলস ইন্টেলিজেন্স ধাপ ২; নমুনা "এলাকা ও দল" পর্দা ৪, মালিক "ok", ১ ডিসেম্বর ২০২৬)।

    ⓘ "কার অধীনে" কেবল নিজের চেয়ে উঁচু পদের চালু মানুষ (নিজের অধীনের কেউ নন); পদ বদলালে সেবা আবার যাচাই করে।
    ⓘ লগইন ঐচ্ছিক; তালিকায় কেবল এই কোম্পানির সেই ব্যবহারকারীরা, যাঁরা অন্য সদস্যের সাথে যুক্ত নন।
--}}
@php $isNew = ! $member->exists; @endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $isNew ? __('sales_intel::team.new') : $member->name }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="$isNew ? __('sales_intel::team.new_title') : $member->code.' · '.$member->name" />
    </x-slot:header>

    <form method="POST" action="{{ $isNew ? route('sales_intel.team.store') : route('sales_intel.team.update', $member) }}" class="max-w-screen-2xl space-y-4">
        @csrf
        @unless ($isNew) @method('PUT') @endunless
        <x-ui.errors />
        @if ($codeRow ?? null)
            {{-- ⭐ কোড মেলানো থেকে এসেছে (পর্দা ২৫) — রাখলেই এই কোডে মেলানো --}}
            <input type="hidden" name="code_map" value="{{ $codeRow->id }}">
            <p role="note" class="rounded-(--radius-field) bg-(--color-badge-info-bg) px-3 py-2 text-sm text-(--color-badge-info-ink)">
                {{ __('sales_intel::connect.codes.new_sr_lead', ['code' => $codeRow->their_code]) }}
            </p>
        @endif

        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <x-ui.field name="code" :label="__('sales_intel::field.code')" :value="old('code', $member->code)" required :hint="__('sales_intel::geo.code_hint')" spellcheck="false" autocomplete="off" translate="no" />
                <x-ui.field name="name" :label="__('sales_intel::field.name')" :value="old('name', $member->name)" required autocomplete="off" />
                <x-ui.field name="phone" type="tel" :label="__('sales_intel::field.phone')" :value="old('phone', $member->phone)" autocomplete="off" />
                <x-ui.select name="position" :label="__('sales_intel::team.position')" :options="\App\Modules\SalesIntel\Http\Controllers\TeamMemberController::positions()"
                             :selected="old('position', $member->position)" required
                             :hint="$hasReports ? __('sales_intel::team.position_hint_reports') : null" />
                <div class="sm:col-span-2">
                    <x-ui.select name="reports_to_id" :label="__('sales_intel::team.boss')" :options="$bosses"
                                 :selected="old('reports_to_id', $member->reports_to_id)" :placeholder="__('sales_intel::team.no_boss')"
                                 :hint="__('sales_intel::team.boss_hint')" />
                </div>
                <x-ui.select name="geo_unit_id" :label="__('sales_intel::team.area')" :options="$areas"
                             :selected="old('geo_unit_id', $member->geo_unit_id)" placeholder="—" />
                <div class="sm:col-span-2">
                    <x-ui.select name="user_id" :label="__('sales_intel::team.login_user')" :options="$users"
                                 :selected="old('user_id', $member->user_id)" :placeholder="__('sales_intel::team.no_login_user')"
                                 :hint="__('sales_intel::team.login_hint')" />
                </div>
                <x-ui.field name="joined_on" type="date" :label="__('sales_intel::team.joined_on')" :value="old('joined_on', $member->joined_on?->format('Y-m-d'))" />
            </div>
            <label class="mt-3 flex items-center gap-2 text-sm">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" class="size-4" @checked(old('is_active', $member->is_active ?? true))>
                {{ __('sales_intel::message.active') }}
            </label>
        </section>

        <div class="flex flex-wrap gap-2">
            <x-ui.button type="submit" tone="primary">{{ __('core.action.save') }}</x-ui.button>
            <x-ui.button tone="secondary" :href="route('sales_intel.team.index')">{{ __('core.action.cancel') }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
