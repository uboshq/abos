{{-- ⭐ S5 — গ্রাহকের খোঁজ: জব নম্বর + ফোন, লগইন ছাড়া ([[TrackController]]) --}}
<x-auth.plain :title="__('service::field.track_title')" :lead="__('service::field.track_lead')">
    @if ($notFound)
        <div role="alert" class="mb-4 rounded-(--radius-field) bg-(--color-badge-danger-bg) px-3 py-2.5 text-sm text-(--color-badge-danger-ink)">
            {{ __('service::field.track_not_found') }}
        </div>
    @endif
    <form method="POST" action="{{ route('service.track.find') }}" class="grid gap-3">
        @csrf
        <x-ui.field name="job_no" :label="__('service::field.document_no')" required />
        <x-ui.field name="phone" type="tel" :label="__('service::field.customer_phone')" required />
        <x-ui.button type="submit" tone="primary" class="w-full">{{ __('service::field.track_button') }}</x-ui.button>
    </form>
</x-auth.plain>
