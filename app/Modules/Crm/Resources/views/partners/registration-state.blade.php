{{-- ⓘ রেজিস্ট্রেশনের অবস্থার ঘর — ব্যাজ, সুরক্ষা কতদিন, কে কবে ঠিক করল --}}
<x-ui.badge :tone="$r->tone()">{{ __('crm::partners.status.' . $r->status) }}</x-ui.badge>
@if ($r->protected_until)<span class="block text-xs">{{ __('crm::partners.protected_until', ['date' => $r->protected_until->format('d M Y')]) }}</span>@endif
@if ($r->decided_at)<span class="block text-xs text-(--color-ink-muted)">{{ __('crm::partners.decided', ['who' => $r->decider?->name, 'when' => $r->decided_at->format('d M Y')]) }}</span>@endif
@if ($r->decision_note)<span class="block text-xs">{{ $r->decision_note }}</span>@endif
