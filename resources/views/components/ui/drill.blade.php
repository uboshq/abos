@props(['source' => null, 'id' => null, 'entry' => null])

{{--
    "এই সংখ্যাটা কোথা থেকে এল" — ক্রস-কাটিং নিয়ম ১, সেকশন ১৫.১১।

    একটাই কম্পোনেন্ট, সব রিপোর্টে। প্রতিটা রিপোর্টে আলাদা করে "sales_invoice
    হলে এই রুট" লিখলে নতুন ডকুমেন্ট টাইপ যোগ হওয়ার পর পুরনো রিপোর্টগুলোতে
    সেটা ক্লিকযোগ্য হত না, আর কেউ খেয়ালও করত না।

    উৎস খুঁজে না পেলে (ডকুমেন্ট বাতিল বা মুছে ফেলা) লিংকটা নিষ্ক্রিয় দেখায়
    কিন্তু কী ছিল তা বলে — রিপোর্ট ভেঙে পড়ে না।
--}}
@php
    $resolver = app(\App\Core\Engines\Drill\DrillResolver::class);

    $sourceType = $source ?? $entry?->source_type;
    $sourceId = $id ?? $entry?->source_id;

    $target = ($sourceType && $sourceId)
        ? $resolver->describe($sourceType, $sourceId)
        : null;

    // ⓘ কাগজের নম্বর হাইফেনে ভেঙে দুই লাইনে যেত (লাইভ অডিট ১৭ নভেম্বর, খ-১৭) — নাম হলে আগের মতোই ভাঙে
    $shown = trim((string) ($slot->isEmpty() ? ($target['document_no'] ?? '') : $slot));
    $oneLine = preg_match('/^[A-Z0-9][A-Z0-9\/-]{2,24}$/', $shown) === 1 ? 'whitespace-nowrap' : '';
@endphp

@if ($target === null)
    @if ($oneLine !== '')<span class="whitespace-nowrap">{{ $slot }}</span>@else{{ $slot }}@endif
{{-- ⚠️ ঠিকানাটা সত্যিই আছে কি না — একটা মডিউল নেই-এমন রুট ঘোষণা করলে (২ অক্টোবর ২০২৬: ReasonCode →
     master_data.reason.show) গোটা রিপোর্ট ৫০০ দিত; এখন সেই এক ঘর কেবল লেখা হয়ে থাকে --}}
{{-- ⓘ কোম্পানির বন্ধ পর্দায় লিংক নয় — চাপলে কেবল ৪০৪ পেত ([[RefuseSwitchedOffScreens::refuses()]], মেনুর একই প্রশ্ন; ডেমো হাঁটা,
     ২৩ ডিসেম্বর ২০২৬: বদলের ইতিহাসে বন্ধ "গাড়ির ধরন"/"মুদ্রার হার"-এর লিংক) --}}
@elseif ($target['resolved'] && $target['route'] && \Illuminate\Support\Facades\Route::has($target['route'][0])
    && ! app(\App\Http\Middleware\RefuseSwitchedOffScreens::class)->refuses($target['route'][0], (array) ($target['route'][1] ?? [])))
    <a href="{{ route($target['route'][0], $target['route'][1] ?? []) }}"
       {{ $attributes->merge(['class' => trim('text-(--color-brand-500) underline-offset-2 hover:underline '.$oneLine)]) }}
       title="{{ $target['label'] }}">
        {{ $slot->isEmpty() ? $target['document_no'] : $slot }}
    </a>
@else
    <span {{ $attributes->merge(['class' => trim('text-(--color-ink-muted) '.$oneLine)]) }}
          title="{{ $target['label'] }}">
        {{ $slot->isEmpty() ? ($target['document_no'] ?? '—') : $slot }}
    </span>
@endif
