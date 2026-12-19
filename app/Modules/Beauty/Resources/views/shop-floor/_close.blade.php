{{-- ⓘ ঘটনা বন্ধ — কী করা হলো লিখে ([[IncidentController::close()]]) --}}
<form method="POST" action="{{ route('beauty.incident.close', ['incident' => $incident->public_id]) }}" id="close-{{ $incident->public_id }}" class="flex items-center gap-1" data-incident-close>
    @csrf
    <div class="w-40 [&_label]:sr-only">
        <x-ui.field :id="'action-'.$incident->public_id" name="action_taken" required maxlength="500" :placeholder="__('beauty::shopfloor.f.action_taken')" :label="__('beauty::shopfloor.f.action_taken')" />
    </div>
    <x-ui.button type="submit" tone="secondary">{{ __('beauty::shopfloor.close') }}</x-ui.button>
</form>
