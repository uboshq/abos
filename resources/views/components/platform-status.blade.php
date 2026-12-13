@props(['status'])
@php
    $tone = match ($status) { 'active' => 'success', 'trial' => 'info', 'requested' => 'pending', 'suspended' => 'danger', 'vendor' => 'inventory', default => 'draft' };
@endphp
<x-ui.badge :tone="$tone">{{ __('platform.status.'.$status) }}</x-ui.badge>
