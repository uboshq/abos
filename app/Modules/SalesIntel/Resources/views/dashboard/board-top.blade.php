{{--
    ⭐ সেলস ইন্টেলিজেন্সের সমস্যা কেন্দ্র — নমুনা v2-এর পর্দা ১ (মালিক "ok", ১ ডিসেম্বর ২০২৬); [[dashboard.module]] একে সবার নিচে বসায়।
    ⓘ রং অবস্থা থেকে, মজুদের বোর্ডের একই ছাঁচে ([[inventory::dashboard.board-top]]): জরুরি লাল, আজ কমলা, এ সপ্তাহে সোনালি, ঠিক আছে সবুজ।
    ⓘ প্রতিটা ঘর লিংক — দৈনিক যাচাইয়ের ঠিক ট্যাবে নামে।
--}}
@php
    $paint = [
        // ⓘ বোতামের লেখা সাদা পটে — রঙের গাঢ় প্রান্ত, যাতে WCAG AA (4.5:1) মেলে (axe, ২ ডিসেম্বর ২০২৬: হালকা কমলা/সোনালি লেখা পড়া যাচ্ছিল না)
        'urgent' => ['bg' => 'linear-gradient(145deg, var(--color-dash-fb7185) 0%, var(--color-dash-e11d48) 45%, var(--color-dash-9f1239) 100%)', 'ink' => 'var(--color-dash-9f1239)'],
        'today' => ['bg' => 'linear-gradient(145deg, var(--color-dash-fdba74) 0%, var(--color-dash-f97316) 45%, var(--color-dash-c2410c) 100%)', 'ink' => 'var(--color-dash-c2410c)'],
        'week' => ['bg' => 'linear-gradient(145deg, var(--color-dash-fcd34d) 0%, var(--color-dash-f59e0b) 45%, var(--color-dash-b45309) 100%)', 'ink' => 'var(--color-dash-b45309)'],
        'ok' => ['bg' => 'linear-gradient(145deg, var(--color-dash-6ee7b7) 0%, var(--color-dash-10b981) 45%, var(--color-dash-047857) 100%)', 'ink' => 'var(--color-dash-047857)'],
    ];
@endphp
<section data-si-problems data-boxed style="width: 100%; background: var(--color-dash-ffffff); border-radius: 1.375rem; padding: 1.125rem 1.25rem; border-top: 0.375rem solid var(--color-dash-ef4444); color: var(--color-dash-111827); display: flex; flex-direction: column; gap: 0.75rem">
    <h2 style="margin: 0; font-size: 1.1875rem; font-weight: 800">{{ __('sales_intel::dashboard.problems') }}</h2>
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(14rem, 1fr)); gap: 0.75rem">
        @foreach ($problems as $x)
            @php $p = $paint[$x['severity']] ?? $paint['week']; @endphp
            <a href="{{ $x['href'] }}" data-si-problem="{{ $x['key'] }}" data-sev="{{ $x['severity'] }}"
               style="display: flex; flex-direction: column; gap: 0.25rem; border-radius: 1rem; padding: 0.75rem 0.875rem; background: {{ $p['bg'] }}; color: var(--color-dash-ffffff); text-decoration: none">
                <span style="font-size: 0.8125rem; font-weight: 700">{{ $x['label'] }}</span>
                <span class="num" style="font-size: 1.875rem; font-weight: 800; line-height: 1.1">{{ $x['count'] }}</span>
                @if ($x['value'] !== '')<span class="num" style="font-size: 0.8125rem; font-weight: 700">{{ $x['value'] }}</span>@endif
                <span style="font-size: 0.75rem; opacity: 0.92; line-height: 1.4">{{ $x['text'] }}</span>
                <span style="font-size: 0.6875rem; font-weight: 800; background: var(--color-dash-ffffff); color: {{ $p['ink'] }}; border-radius: 0.5rem; padding: 0.1875rem 0.5625rem; width: fit-content; margin-top: 0.125rem">{{ $x['action'] }} →</span>
            </a>
        @endforeach
    </div>
</section>
