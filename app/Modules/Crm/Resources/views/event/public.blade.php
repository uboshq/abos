{{-- ⭐ ইভেন্টের খোলা পাতা ([[EventPublicController]]) --}}
<x-auth.plain :title="$event->title" :lead="$company?->name() ?? ''">
    <x-ui.errors />

    <dl class="mb-3 grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-sm">
        <dt class="text-(--color-ink-muted)">{{ __('crm::event.when') }}</dt>
        <dd class="tabular-nums">{{ $event->starts_at->format('D, d M Y, H:i') }} – {{ $event->ends_at->format('H:i') }}</dd>
        @if ($event->place)
            <dt class="text-(--color-ink-muted)">{{ __('crm::event.place') }}</dt>
            <dd>{{ $event->place }}</dd>
        @endif
        @if ($event->online_link)
            <dt class="text-(--color-ink-muted)">{{ __('crm::event.online') }}</dt>
            <dd>{{ __('crm::event.link_after') }}</dd>
        @endif
        @if ($left !== null)
            <dt class="text-(--color-ink-muted)">{{ __('crm::event.left') }}</dt>
            <dd class="tabular-nums">{{ $left }}</dd>
        @endif
    </dl>
    @if ($event->about)
        <div class="mb-3 space-y-2 text-sm">
            @foreach (preg_split('/\R{2,}/u', $event->about) as $para)
                <p>{!! nl2br(e($para)) !!}</p>
            @endforeach
        </div>
    @endif

    @if ($open && ($left === null || $left > 0))
        <form method="POST" action="{{ route('crm.event.register', $token) }}" class="grid gap-3">
            @csrf
            <x-ui.field name="name" :label="__('crm::event.your_name')" :value="old('name')" required />
            <x-ui.field name="phone" type="tel" :label="__('crm::event.phone')" :value="old('phone')" />
            <x-ui.field name="email" type="email" :label="__('crm::event.email')" :value="old('email')" />
            <div class="hidden" aria-hidden="true">
                <label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
            </div>
            <x-ui.button type="submit" tone="primary">{{ __('crm::event.sign_up') }}</x-ui.button>
        </form>
    @else
        <p class="text-sm text-(--color-ink-muted)">{{ __('crm::event.closed_or_full') }}</p>
    @endif
</x-auth.plain>
