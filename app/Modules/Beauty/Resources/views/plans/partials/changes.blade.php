{{-- ⓘ একটা বদলের ঘরগুলো — ঘর: আগে → পরে। ⛔ মান FieldSecurity::show() দিয়ে — অন্য অডিটের দরজার মতোই ঢাকা (EveryAuditDoorHidesTheSalaryTest) --}}
<ul class="space-y-0.5 text-xs">
    @forelse ($changes as $c)
        <li><span class="font-medium">{{ $c->field }}</span>: <span class="text-(--color-ink-muted)">{{ \Illuminate\Support\Str::limit((string) \App\Core\Security\FieldSecurity::show($trail->auditable_type, $c->field, $c->old_value ?? '—', $trail->auditable_id), 80) }}</span> → {{ \Illuminate\Support\Str::limit((string) \App\Core\Security\FieldSecurity::show($trail->auditable_type, $c->field, $c->new_value ?? '—', $trail->auditable_id), 80) }}</li>
    @empty
        <li>{{ $event ?? '—' }}</li>
    @endforelse
</ul>
