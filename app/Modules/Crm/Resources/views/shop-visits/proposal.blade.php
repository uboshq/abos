{{--
    ⭐ প্রস্তাবের কাগজ — যাচাইয়ের উত্তর থেকে নিজে তৈরি ([[ShopVisitController::proposal()]]; মালিক, ২২ ডিসেম্বর ২০২৬, সিদ্ধান্ত ৬ ক)।
    ⓘ ছাপা/PDF: "ছাপুন" ব্রাউজারের ছাপা খোলে (`?print=1`); WhatsApp: দোকানের নম্বরে লেখাটা তৈরি করে খোলে। "রাজি" চাপলে চালু করার সারিতে।
--}}
@php
    $box = 'rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4';
    $dl = 'grid grid-cols-1 gap-x-6 gap-y-2 text-sm sm:grid-cols-[12rem_1fr]';
    $taka = fn ($v) => $v === null ? '—' : '৳'.\App\Core\Support\Money::format((string) $v, 0);
    $said = collect((array) $visit->answers)
        ->map(function ($a) {
            $v = $a['value'] ?? null;
            $text = match (true) {
                ($a['kind'] ?? '') === 'yes_no' && in_array($v, ['yes', 'no'], true) => $v === 'yes' ? __('crm::shop_visit.yes') : __('crm::shop_visit.no_'),
                is_array($v) => implode(' · ', $v),
                default => (string) $v,
            };

            return filled($text) ? ['q' => (string) ($a['q'] ?? ''), 'a' => $text] : null;
        })->filter()->values();
    $packages = collect((array) $visit->package)->map(fn ($p) => __('crm::shop_visit.pkg_'.$p))->implode(' · ');
    $moduleNames = collect($modules['modules'])->map(fn ($m) => __('crm::onboarding.mod_'.$m))->implode(' · ');
    $deviceNames = collect($modules['devices'])->map(fn ($d) => __('crm::shop_visit.pkg_'.$d))->implode(' · ');
    $digits = preg_replace('/\D+/', '', (string) ($visit->whatsapp ?: $visit->phone));
    $wa = $digits === '' ? null : (str_starts_with($digits, '0') ? '88'.$digits : $digits);
    $waText = implode("\n", array_filter([
        __('crm::onboarding.wa_head', ['shop' => $visit->shop_name, 'company' => $company]),
        $packages !== '' ? __('crm::shop_visit.package').': '.$packages : null,
        __('crm::onboarding.monthly').': '.$taka($visit->offered_price),
        __('crm::onboarding.setup').': '.$taka($visit->setup_fee),
        __('crm::onboarding.modules').': '.$moduleNames,
    ]));
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('crm::onboarding.proposal') }} · {{ $visit->shop_name }}</x-slot:title>

    <x-slot:header>
        <x-ui.page-header :title="__('crm::onboarding.proposal').' · '.$visit->shop_name" :subtitle="$visit->document_no.' · '.now()->format('d-m-Y')">
            <x-slot:actions>
                <x-ui.button :href="route('crm.shop_visit.show', $visit->public_id)">{{ __('crm::shop_visit.show_h') }}</x-ui.button>
                <x-ui.button icon="printer" :href="request()->fullUrlWithQuery(['print' => 1])" data-proposal-print>{{ __('crm::onboarding.print') }}</x-ui.button>
                @if ($wa !== null)
                    <x-ui.button :href="'https://wa.me/'.$wa.'?text='.rawurlencode($waText)" target="_blank" rel="noopener" data-proposal-whatsapp>WhatsApp</x-ui.button>
                @endif
                @if ($onboarding === null)
                    <form method="POST" action="{{ route('crm.shop_visit.agree', $visit->public_id) }}">
                        @csrf
                        <x-ui.button type="submit" tone="success" data-proposal-agree>{{ __('crm::onboarding.agree') }}</x-ui.button>
                    </form>
                @else
                    @can('crm.visit.view_all')
                        <x-ui.button tone="primary" :href="route('crm.onboarding.index')" data-proposal-queue>{{ __('crm::onboarding.in_queue', ['step' => __('crm::onboarding.step_'.$onboarding->step)]) }}</x-ui.button>
                    @endcan
                @endif
            </x-slot:actions>
        </x-ui.page-header>
    </x-slot:header>
    @if (request()->boolean('print'))<span hidden data-print-on-load></span>@endif

    <div class="mx-auto grid max-w-3xl gap-4" data-proposal="{{ $visit->public_id }}">
        <section class="{{ $box }}">
            <p class="text-sm text-(--color-ink-muted)">{{ $company }}</p>
            <h2 class="text-lg font-semibold">{{ __('crm::onboarding.to', ['shop' => $visit->shop_name]) }}</h2>
            <dl class="{{ $dl }} mt-3">
                <dt class="text-(--color-ink-muted)">{{ __('crm::shop_visit.owner_name') }}</dt><dd>{{ $visit->owner_name ?: '—' }}</dd>
                <dt class="text-(--color-ink-muted)">{{ __('crm::shop_visit.address') }}</dt><dd>{{ $visit->address ?: '—' }}</dd>
                <dt class="text-(--color-ink-muted)">{{ __('crm::shop_visit.phone') }}</dt><dd class="tabular-nums">{{ $visit->phone ?: '—' }}</dd>
            </dl>
        </section>

        <section class="{{ $box }}" data-proposal-said>
            <h2 class="mb-2 font-semibold">{{ __('crm::onboarding.you_said') }}</h2>
            @if ($said->isEmpty() && blank($visit->own_words))
                <p class="text-sm text-(--color-ink-muted)">—</p>
            @else
                <dl class="{{ $dl }}">
                    @foreach ($said as $row)
                        <dt class="text-(--color-ink-muted)">{{ $row['q'] }}</dt><dd>{{ $row['a'] }}</dd>
                    @endforeach
                </dl>
                @if (filled($visit->own_words))<p class="mt-3 text-sm">“{{ $visit->own_words }}”</p>@endif
            @endif
        </section>

        <section class="{{ $box }}" data-proposal-offer>
            <h2 class="mb-2 font-semibold">{{ __('crm::onboarding.offer') }}</h2>
            <dl class="{{ $dl }}">
                <dt class="text-(--color-ink-muted)">{{ __('crm::shop_visit.package') }}</dt><dd>{{ $packages ?: '—' }}</dd>
                <dt class="text-(--color-ink-muted)">{{ __('crm::shop_visit.users_count') }}</dt><dd class="tabular-nums">{{ $visit->users_count ?? '—' }}</dd>
                <dt class="text-(--color-ink-muted)">{{ __('crm::onboarding.modules') }}</dt><dd data-proposal-modules>{{ $moduleNames }}</dd>
                @if ($deviceNames !== '')<dt class="text-(--color-ink-muted)">{{ __('crm::onboarding.devices') }}</dt><dd>{{ $deviceNames }}</dd>@endif
                <dt class="text-(--color-ink-muted)">{{ __('crm::onboarding.monthly') }}</dt><dd class="text-lg font-bold tabular-nums" data-proposal-monthly>{{ $taka($visit->offered_price) }}</dd>
                <dt class="text-(--color-ink-muted)">{{ __('crm::onboarding.setup') }}</dt><dd class="tabular-nums" data-proposal-setup>{{ $taka($visit->setup_fee) }}</dd>
                @if (filled($visit->proposal_note))<dt class="text-(--color-ink-muted)">{{ __('crm::shop_visit.proposal_note') }}</dt><dd>{{ $visit->proposal_note }}</dd>@endif
            </dl>
        </section>

        <section class="{{ $box }}">
            <h2 class="mb-2 font-semibold">{{ __('crm::onboarding.how_h') }}</h2>
            <ol class="list-inside list-decimal space-y-1 text-sm">
                @foreach (\App\Modules\Crm\Models\Onboarding::STEPS as $n => $field)
                    <li>{{ __('crm::onboarding.step_'.$n) }}</li>
                @endforeach
            </ol>
        </section>
    </div>
</x-layouts.app>
