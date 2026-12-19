{{-- ⓘ ঘটনা বন্ধ — কী করা হলো লিখে ([[IncidentController::close()]]) --}}
<form method="POST" action="{{ route('beauty.incident.close', ['incident' => $incident->public_id]) }}" id="close-{{ $incident->public_id }}" class="flex items-center gap-1" data-incident-close>
    @csrf
    <input name="action_taken" required maxlength="500" aria-label="{{ __('beauty::shopfloor.f.action_taken') }}" placeholder="{{ __('beauty::shopfloor.f.action_taken') }}"
        class="w-40 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-sm">
    <x-ui.button type="submit" tone="secondary">{{ __('beauty::shopfloor.close') }}</x-ui.button>
</form>
