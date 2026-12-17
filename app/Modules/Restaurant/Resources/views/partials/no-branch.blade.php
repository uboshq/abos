{{-- ⓘ চলতি শাখা নেই বা নাগালের বাইরে — পাতা খালি থাকে, কারণটা এখানে বলা হয় ([[RestaurantBranch]]) --}}
@if (\App\Modules\Restaurant\Services\RestaurantBranch::current() === null)
    <p class="rounded-(--radius-card) border border-(--color-warning) bg-(--color-surface-card) p-3 text-sm font-semibold text-(--color-badge-pending-ink)" role="status">{{ __('restaurant::orders.no_branch') }}</p>
@endif
