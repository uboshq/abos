{{-- "আমার দিন"-এর এক সারি — কে, কখন, ফোনে কল (tel:), শেষ বা বাতিল ([[ActivityController]]) --}}
@inject('fieldGuard', 'App\Modules\Crm\Services\FieldGuard')
@php
    $lead = $a->lead_id ? ($leads[$a->lead_id] ?? null) : null;
    $customer = $a->customer_id ? ($customers[$a->customer_id] ?? null) : null;
    $phone = $lead?->phone ?: $customer?->phone;
    $dial = $phone && $fieldGuard->seesContact() ? preg_replace('/[^0-9+]/', '', (string) $phone) : null;
    $late = $a->status === 'open' && $a->due_at->lt(now());
    $recording = $a->kind === 'call' ? ($recordings[$a->id] ?? null) : null;
@endphp
<tr>
    <td class="tabular-nums">{{ $a->due_at->format($a->due_at->isToday() ? 'H:i' : 'd M, H:i') }}
        @if ($late)
            <x-ui.badge tone="danger">{{ __('crm::activity.late') }}</x-ui.badge>
        @endif
    </td>
    <td><x-ui.badge tone="info">{{ __('crm::activity.kind.' . $a->kind) }}</x-ui.badge></td>
    <td>
        {{ $a->subject }}
        @if ($a->location)
            <span class="text-(--color-ink-muted)">· {{ $a->location }}</span>
        @endif
        @if ($a->status === 'done' && $a->outcome)
            <p class="text-xs text-(--color-ink-muted)">{{ $a->outcome }}</p>
        @endif
        @if ($recording)
            <div class="mt-1 flex flex-wrap items-center gap-2" data-call-recording>
                <audio controls preload="none" src="{{ route('crm.activity.recording.play', $a->id) }}" class="h-8"></audio>
                <form method="POST" action="{{ route('crm.activity.recording.forget', $a->id) }}">
                    @csrf
                    <x-ui.button type="submit" tone="secondary">{{ __('crm::activity.rec_forget') }}</x-ui.button>
                </form>
            </div>
        @elseif ($a->kind === 'call' && $recordingOn && $a->status !== 'cancelled')
            <form method="POST" action="{{ route('crm.activity.recording.keep', $a->id) }}" enctype="multipart/form-data" class="mt-1 flex flex-wrap items-center gap-2 text-xs" data-call-recording-form>
                @csrf
                <input type="file" name="recording" required accept="audio/*,.mp3,.wav,.ogg,.m4a,.aac,.amr" aria-label="{{ __('crm::activity.rec_file') }}" class="text-xs">
                <label class="flex items-center gap-1">
                    <input type="checkbox" name="told" value="1" required>
                    {{ __('crm::activity.rec_told') }}
                </label>
                <x-ui.button type="submit" tone="secondary">{{ __('crm::activity.rec_keep') }}</x-ui.button>
            </form>
        @endif
    </td>
    <td>
        @if ($lead)
            <a class="text-(--color-link) hover:underline" href="{{ route('sales.lead.show', $lead->id) }}">{{ $lead->name }}</a>
        @elseif ($customer)
            {{ $customer->name() }}
        @else
            -
        @endif
        @if ($dial)
            <a class="ml-1 text-(--color-link) hover:underline" href="tel:{{ $dial }}" data-call>{{ __('crm::activity.call') }} {{ $phone }}</a>
        @endif
    </td>
    <td>
        @if ($a->status === 'open')
            <form method="POST" action="{{ route('crm.activity.done', $a->id) }}" class="flex flex-wrap items-center gap-1">
                @csrf
                <input type="text" name="outcome" required maxlength="500" aria-label="{{ __('crm::activity.outcome') }}" placeholder="{{ __('crm::activity.outcome') }}"
                       class="w-44 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-xs">
                <x-ui.button type="submit" tone="secondary">{{ __('crm::activity.finish') }}</x-ui.button>
            </form>
            <form method="POST" action="{{ route('crm.activity.cancel', $a->id) }}" class="mt-1 flex flex-wrap items-center gap-1">
                @csrf
                <input type="text" name="reason" required maxlength="500" aria-label="{{ __('crm::activity.reason') }}" placeholder="{{ __('crm::activity.reason') }}"
                       class="w-44 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 text-xs">
                <x-ui.button type="submit" tone="secondary">{{ __('crm::activity.cancel') }}</x-ui.button>
            </form>
        @else
            <x-ui.badge tone="success">{{ __('crm::activity.status.' . $a->status) }}</x-ui.badge>
        @endif
    </td>
</tr>
