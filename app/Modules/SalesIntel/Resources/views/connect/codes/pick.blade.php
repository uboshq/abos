{{-- ⭐ এক সারির "আমাদের সারি" — মেলানো হলে নাম; না হলে বাছাই (প্রস্তাব আগে থেকে বাছা) আর "পাকা করুন" (নমুনা v6-এর পর্দা ২৫) --}}
@if ($row->isMapped())
    <span>{{ $choices[$row->our_id] ?? '#'.$row->our_id }}</span>
@else
    <form method="POST" action="{{ route('sales_intel.connect.codes.map', $row) }}" class="flex items-center gap-2">
        @csrf
        <select name="our_id" required aria-label="{{ __('sales_intel::connect.codes.ours') }} — {{ $row->their_code }}"
            class="h-(--spacing-field-compact) min-w-0 flex-1 rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 text-sm text-(--color-ink)">
            <option value="">{{ __('sales_intel::connect.codes.pick') }}</option>
            @foreach ($choices as $id => $label)
                <option value="{{ $id }}" @selected((int) $row->suggested_id === (int) $id)>{{ $label }}</option>
            @endforeach
        </select>
        <x-ui.button type="submit" tone="secondary">{{ __('sales_intel::connect.codes.confirm') }}</x-ui.button>
    </form>
    @if ($row->kind === 'sr')
        {{-- ⭐ "নতুন SR বানান" (পর্দা ২৫) — তাদের নাম-ফোন বসানো ফর্ম; রাখলেই এই কোডে মেলানো, অপেক্ষার এন্ট্রি আবার দেখা --}}
        <a href="{{ route('sales_intel.team.create', ['code_map' => $row->id]) }}" class="mt-1 inline-block text-xs text-(--color-link) underline-offset-2 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2">
            {{ __('sales_intel::connect.codes.new_sr') }}
        </a>
    @endif
@endif
