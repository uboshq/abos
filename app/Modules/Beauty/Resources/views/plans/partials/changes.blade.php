{{-- ⓘ একটা বদলের ঘরগুলো — ঘর: আগে → পরে --}}
<ul class="space-y-0.5 text-xs">
    @forelse ($changes as $c)
        <li><span class="font-medium">{{ $c->field }}</span>: <span class="text-(--color-ink-muted)">{{ \Illuminate\Support\Str::limit((string) ($c->old_value ?? '—'), 80) }}</span> → {{ \Illuminate\Support\Str::limit((string) ($c->new_value ?? '—'), 80) }}</li>
    @empty
        <li>{{ $event ?? '—' }}</li>
    @endforelse
</ul>
