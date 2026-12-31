{{-- ⭐ সংযোগ পরীক্ষার ফল — গেটওয়ে আর কুরিয়ার দুই পাতাতেই; অন্য পক্ষের কথা হুবহু, escape করা --}}
@if (is_array($result = session('connection')) && ($result['of'] ?? null) === $of)
    <p role="status" data-connection="{{ $result['ok'] ? 'ok' : 'no' }}"
       class="rounded-(--radius-field) px-3 py-2 text-sm {{ $result['ok'] ? 'bg-(--color-badge-success-bg) text-(--color-badge-success-ink)' : 'bg-(--color-badge-danger-bg) text-(--color-badge-danger-ink)' }}">
        {{ $result['ok'] ? __('commerce::payment.connection.ok') : ($result['said'] === null ? __('commerce::payment.connection.silent') : __('commerce::payment.connection.no')) }}
        @if (filled($result['said'] ?? null)) {{ $result['said'] }} @endif
    </p>
@endif
