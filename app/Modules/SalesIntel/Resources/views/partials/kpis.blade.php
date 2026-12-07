{{--
    ⭐ সংখ্যার ঘর — নমুনা v4-এর পর্দা ১৩ (আজকের কাজ) আর ১৭ (পূর্বাভাস)-এর মাথার সারি।

    $items: [['label' => …, 'value' => …, 'note' => … (ঐচ্ছিক), 'tone' => 'chart-1'…'chart-8'|'danger'|'success'|'warning', 'down' => bool (note লাল),
             'href' => … (ঐচ্ছিক — পুরো ঘর লিংক)], …]
    ⓘ বাঁ দিকে রঙের দাগ (নমুনার --k), মান বড় আর সংখ্যার ফন্টে; ঘরগুলো জায়গা ভাগ করে নেয়, ৩৭৫-এ এক কলামে নামে।
--}}
@php
    // ⓘ Tailwind কেবল পুরো লেখা ক্লাস চেনে — জোড়া লাগানো নাম নয়
    $wide = [1 => 'xl:grid-cols-1', 2 => 'xl:grid-cols-2', 3 => 'xl:grid-cols-3', 4 => 'xl:grid-cols-4', 5 => 'xl:grid-cols-5'][min(max(count($items), 1), 5)];
@endphp
<div data-si-kpis class="grid gap-3 sm:grid-cols-2 {{ $wide }}">
    @foreach ($items as $k)
        @php
            $tag = isset($k['href']) ? 'a' : 'div';
            $tone = $k['tone'] ?? 'chart-1';
        @endphp
        <{{ $tag }} @isset($k['href']) href="{{ $k['href'] }}" @endisset data-kpi
            class="block rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-3 @isset($k['href']) hover:border-(--color-border-strong) @endisset"
            style="border-inline-start: 0.3125rem solid var(--color-{{ $tone }})">
            <small class="block text-xs text-(--color-ink-muted)">{{ $k['label'] }}</small>
            <b class="num mt-0.5 block text-xl font-bold leading-tight">{{ $k['value'] }}</b>
            @if (filled($k['note'] ?? null))
                <span class="num mt-0.5 block text-2xs {{ ($k['down'] ?? false) ? 'text-(--color-danger)' : 'text-(--color-ink-muted)' }}">{{ $k['note'] }}</span>
            @endif
        </{{ $tag }}>
    @endforeach
</div>
