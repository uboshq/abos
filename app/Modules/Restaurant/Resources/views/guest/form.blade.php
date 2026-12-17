{{-- ⭐ অতিথি-খাতা — লেখা/বদলানো ([[GuestController]]); গ্রাহক বাছা কেবল নতুনে --}}
@php($diets = collect(\App\Modules\Restaurant\Models\GuestProfile::DIETS)->mapWithKeys(fn ($d) => [$d => __('restaurant::screen.gu_diet_is.'.$d)])->all())
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $guest->exists ? $guest->customer?->name() : __('restaurant::screen.gu_new') }}</x-slot:title>
    <x-ui.page-header :title="$guest->exists ? (string) $guest->customer?->name() : __('restaurant::screen.gu_new')" />

    <form method="POST" action="{{ $guest->exists ? route('restaurant.guest.update', ['guest' => $guest->id]) : route('restaurant.guest.store') }}">
        @csrf
        @if ($guest->exists) @method('PUT') @endif
        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <div class="grid gap-3 sm:grid-cols-3">
                @unless ($guest->exists)
                    <label class="block sm:col-span-3">
                        <span class="mb-1 block text-sm font-medium">{{ __('restaurant::screen.gu_customer') }}</span>
                        <x-ui.party-search name="customer_id" :options="$customers" :selected="old('customer_id')" />
                    </label>
                @endunless
                <x-ui.select name="diet" :label="__('restaurant::screen.gu_diet')" :options="$diets" :selected="old('diet', $guest->diet)" />
                <x-ui.field name="allergies" :label="__('restaurant::screen.gu_allergies')" :value="old('allergies', $guest->allergies)" />
                <x-ui.field name="likes" :label="__('restaurant::screen.gu_likes')" :value="old('likes', $guest->likes)" />
                <x-ui.field name="seating" :label="__('restaurant::screen.gu_seating')" :value="old('seating', $guest->seating)" />
                <div class="sm:col-span-2"><x-ui.field name="note" :label="__('restaurant::screen.note')" :value="old('note', $guest->note)" /></div>
            </div>
        </section>
        <x-ui.form-actions :cancel="route('restaurant.guest.index')" />
    </form>
</x-layouts.app>
