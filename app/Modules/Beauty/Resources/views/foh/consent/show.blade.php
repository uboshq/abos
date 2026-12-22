{{-- ⭐ বিউটি — সই-করা সম্মতি (গোপন; দেখা অডিটে — [[ConsentEngine::viewSensitive()]]) --}}
<x-layouts.app :menu="$menu">
    <x-ui.errors />
    <x-slot:title>{{ __('beauty::foh.consent.title') }}</x-slot:title>

    {{-- ⭐ মাথার "⋯" — সব সম্মতি, ইতিহাস (Tab2-এর ফর্ম-পাহারা, 19 Dec 2026); সই-করা উত্তর বদলায় না, তাই সম্পাদনা নেই --}}
    <x-ui.page-header :more="[
        ['label' => __('beauty::list.action.all_consents'), 'icon' => 'list', 'url' => route('beauty.consent.index')],
        ...\App\Core\Support\RowMenu::look(null, (string) $consent->signer_name, 'beauty'),
    ]" :title="$consent->form?->name.' · '.$consent->signer_name" :subtitle="__('beauty::foh.consent.viewed_note')" />

    <section data-boxed data-consent-answers class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <p class="mb-2 text-xs text-(--color-ink-muted)">{{ __('beauty::foh.consent.version', ['n' => $consent->version]) }} · {{ $consent->signed_at?->format('d/m/Y H:i') }}</p>
        <ul class="divide-y divide-(--color-border) text-sm">
            @foreach ((array) $consent->questions as $q)
                <li class="flex justify-between gap-2 py-2"><span>{{ $q['text'] }}</span><b>{{ ($a = ($consent->answers[$q['key']] ?? null)) ? __('beauty::foh.consent.'.$a) : '—' }}</b></li>
            @endforeach
            <li class="flex justify-between gap-2 py-2"><span>{{ __('beauty::foh.consent.photo_consent') }}</span><b>{{ $consent->photo_consent ? __('beauty::foh.consent.yes') : __('beauty::foh.consent.no') }}</b></li>
        </ul>
        @if ($consent->signature)
            <img src="{{ $consent->signature }}" alt="{{ __('beauty::foh.consent.sign_here') }}" class="mt-3 max-h-24 w-auto rounded-(--radius-field) border border-(--color-border) bg-white">
        @endif
    </section>
</x-layouts.app>
