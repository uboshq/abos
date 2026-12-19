{{--
    ⭐ C7 — জেতা চুক্তির কৃতিত্ব, মাসে ([[DealCreditController]])। ⛔ কমিশনের টাকা নয় — কেবল কার নামে কত বিক্রি।
--}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::credit.title') }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::credit.title')" :subtitle="__('crm::credit.note')" />
    </x-slot:header>

    <form method="GET" action="{{ route('crm.credit.index') }}" class="mb-4 flex flex-wrap items-end gap-2">
        <x-ui.month name="month" :value="$ym" />
        <x-ui.button type="submit" tone="secondary">{{ __('crm::credit.show') }}</x-ui.button>
    </form>

    {{-- ⓘ মাসের কৃতিত্ব, জন প্রতি — হিসাবের রিপোর্ট (DealCredits), সারি মানুষ, রেকর্ড নয় --}}
    <section data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <x-ui.table :rows="$rows" :empty="__('crm::credit.none')" :columns="[
            ['key' => 'name', 'label' => __('crm::credit.person'), 'render' => fn ($r) => $r['name']],
            ['key' => 'deals', 'label' => __('crm::credit.deals'), 'numeric' => true, 'width' => '7rem', 'render' => fn ($r) => (string) $r['deals']],
            ['key' => 'credit', 'label' => __('crm::credit.credit'), 'numeric' => true, 'width' => '11rem', 'render' => fn ($r) => \App\Core\Support\Money::format($r['credit'])],
        ]" />
        @if ($canManage)
            <dl class="grid grid-cols-[1fr_auto] gap-x-4 gap-y-1 border-t border-(--color-border) px-4 py-2 text-sm">
                <dt class="text-end">{{ __('crm::credit.unassigned') }}</dt><dd class="text-end"><x-ui.amount :value="$unassigned" /></dd>
                <dt class="text-end font-semibold">{{ __('crm::credit.total') }}</dt><dd class="text-end font-semibold"><x-ui.amount :value="$total" /></dd>
            </dl>
        @endif
    </section>
</x-layouts.app>
