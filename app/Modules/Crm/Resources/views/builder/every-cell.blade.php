{{-- ⓘ রাখা রিপোর্ট কত দিন পরপর মেইলে যাবে — সারির ঘরে বাছাই ([[ReportBuilderController::every()]]) --}}
<form method="POST" action="{{ route('crm.builder.every', $report->id) }}" class="flex items-end gap-2">
    @csrf
    <x-ui.select name="frequency" :id="'every-' . $report->id" :label="__('crm::builder.every')" :options="['off' => __('crm::builder.every_off'), 'daily' => __('crm::builder.every_daily'), 'weekly' => __('crm::builder.every_weekly'), 'monthly' => __('crm::builder.every_monthly')]" :selected="$mine?->is_active ? $mine->frequency : 'off'" />
    <x-ui.button type="submit" tone="secondary">{{ __('crm::builder.every_set') }}</x-ui.button>
</form>
@if ($mine && ! $mine->is_active)
    <x-ui.badge tone="danger">{{ __('crm::builder.every_why.' . $mine->stopped_because) }}</x-ui.badge>
@endif
