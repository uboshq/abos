{{-- ⓘ টাইমলাইনের সারির "কী" ঘর — ধরন, বাতিল হলে চিহ্ন --}}
{{ __('crm::timeline.kind.' . $e->kind) }}
@if ($e->status === 'cancelled')
    <x-ui.badge tone="draft">{{ __('crm::timeline.cancelled') }}</x-ui.badge>
@endif
