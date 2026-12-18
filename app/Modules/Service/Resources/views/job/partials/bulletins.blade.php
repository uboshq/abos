{{-- ⭐ সার্ভিসের ফাঁক ২৩৪ — এই মডেলের সার্ভিস বুলেটিন (কাজের পাতায়, শুধু দেখা) --}}
@php($bulletins = \App\Modules\Service\Models\Bulletin::forJob($job))
@if ($bulletins->isNotEmpty())
    <section data-boxed data-job-bulletins class="mb-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
        <h2 class="mb-2 font-semibold">{{ __('service::field.bulletins_for_model') }}</h2>
        <ul class="divide-y divide-(--color-border)">
            @foreach ($bulletins as $b)
                <li class="py-2" data-bulletin="{{ $b->id }}"><b>{{ $b->title }}</b><div class="whitespace-pre-line">{{ $b->body }}</div></li>
            @endforeach
        </ul>
    </section>
@endif
