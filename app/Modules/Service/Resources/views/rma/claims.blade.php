@php
    use App\Modules\Service\Models\JobCard;
    use Illuminate\Support\HtmlString;

    $columns = [
        ['key' => 'document_no', 'label' => __('service::doc.job'), 'width' => '9rem',
         'render' => fn ($j) => new HtmlString('<a class="font-medium text-(--color-link) hover:underline" href="'.e(route('service.job.show', ['job' => $j->id])).'">'.e($j->document_no).'</a>')],
        ['key' => 'model', 'label' => __('service::field.device'), 'width' => '13rem', 'render' => fn ($j) => $j->deviceName()],
        ['key' => 'intake_kind', 'label' => __('service::field.intake_kind'), 'width' => '10rem', 'render' => fn ($j) => __('service::field.kind_short.'.$j->intake_kind)],
        ['key' => 'warranty_kind', 'label' => __('service::field.warranty'), 'width' => '9rem',
         'render' => fn ($j) => $j->warranty_kind ? __('service::field.warranty_kind_is.'.$j->warranty_kind) : null],
        ['key' => 'claim_amount', 'label' => __('service::field.claim_amount'), 'width' => '8rem', 'align' => 'end', 'total' => 'money',
         'render' => fn ($j) => $j->claim_amount !== null ? \App\Core\Support\Money::format((string) $j->claim_amount) : null],
        ['key' => 'claim_state', 'label' => __('service::field.claim_state'), 'width' => '8rem',
         'render' => fn ($j) => $j->claim_state ? __('service::field.claim_state_is.'.$j->claim_state) : '—'],
        // ⭐ ফাঁক ৯৬ — এল, বাকি, বয়স
        ['key' => 'claim_received', 'label' => __('service::field.claim_received'), 'width' => '8rem', 'align' => 'end',
         'render' => fn ($j) => $j->claim_received !== null ? \App\Core\Support\Money::format((string) $j->claim_received) : null],
        ['key' => 'claim_due', 'label' => __('service::field.claim_due'), 'width' => '8rem', 'align' => 'end',
         'render' => fn ($j) => $j->claim_state === 'open' && $j->claim_amount !== null ? \App\Core\Support\Money::format(bcsub((string) $j->claim_amount, (string) ($j->claim_received ?? '0'), 4)) : null],
        ['key' => 'claim_age', 'label' => __('service::field.claim_age'), 'width' => '6rem', 'align' => 'end',
         'render' => fn ($j) => $j->claim_state === 'open' ? (string) (int) ($j->claim_opened_on ?? $j->received_at ?? now())->diffInDays(now()) : null],
        ['key' => 'claim_settled_on', 'label' => __('service::field.claim_settled_on'), 'width' => '8rem', 'render' => fn ($j) => $j->claim_settled_on?->format('d/m/Y')],
        // ⭐ ফাঁক ২০১ — দাবির টাকার রসিদ
        ['key' => 'claim_voucher_id', 'label' => __('service::field.claim_voucher'), 'width' => '9rem',
         'render' => fn ($j) => $j->claimVoucher === null ? null : new HtmlString('<a class="text-(--color-link) hover:underline" href="'.e(route('accounts.voucher.show', ['voucher' => $j->claimVoucher->id])).'">'.e($j->claimVoucher->document_no).'</a> · '.e(__('service::field.claim_voucher_is.'.($j->claimVoucher->isCancelled() ? 'cancelled' : (\App\Modules\Service\Services\CostBooking::state($j->claimVoucher, (string) $j->claim_received) === 'mismatch' ? 'mismatch' : ($j->claimVoucher->isPosted() ? 'posted' : 'draft'))))))],
    ];
    $facetPanel = \App\Core\ListFilter\Facets::panel([
        \App\Core\ListFilter\Facets::pick('state', __('service::field.claim_state'),
            collect(JobCard::CLAIM_STATES)->mapWithKeys(fn ($s) => [$s => __('service::field.claim_state_is.'.$s)])->all(), '—'),
    ]);
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('service::menu.warranty_claims') }}</x-slot:title>
    {{-- ⭐ ফাঁক ৯৬ — দাবির টাকা মেলানো --}}
    <section data-boxed data-claim-recon class="mb-4 grid gap-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 lg:grid-cols-3">
        <dl class="grid grid-cols-2 gap-x-4 gap-y-1 text-sm">
            @foreach (['claimed', 'received', 'outstanding', 'waived', 'rejected'] as $k)
                <dt class="text-(--color-ink-muted)">{{ __('service::field.claim_recon_is.'.$k) }}</dt>
                <dd class="text-end tabular-nums">{{ \App\Core\Support\Money::format($recon[$k]) }}</dd>
            @endforeach
        </dl>
        <dl class="grid grid-cols-2 gap-x-4 gap-y-1 text-sm" data-claim-ages>
            @foreach ($recon['ages'] as $bucket => $amount)
                <dt class="text-(--color-ink-muted)">{{ __('service::field.claim_age_is.'.$bucket) }}</dt>
                <dd class="text-end tabular-nums">{{ \App\Core\Support\Money::format($amount) }}</dd>
            @endforeach
        </dl>
        <dl class="grid grid-cols-2 gap-x-4 gap-y-1 text-sm" data-claim-brands>
            @forelse ($recon['brands'] as $b)
                <dt class="text-(--color-ink-muted)">{{ $b['brand'] }} ({{ $b['jobs'] }})</dt>
                <dd class="text-end tabular-nums">{{ \App\Core\Support\Money::format($b['outstanding']) }}</dd>
            @empty
                <dt class="col-span-2 text-(--color-ink-muted)">{{ __('service::message.no_rows') }}</dt>
            @endforelse
        </dl>
    </section>

    {{-- ⭐ ফাঁক ২০১ — "এল" টাকা খাতার সাথে মেলানো --}}
    <section data-boxed data-claim-books class="mb-4 flex flex-wrap items-end gap-6 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
        <dl class="grid grid-cols-2 gap-x-4 gap-y-1 text-sm">
            @foreach (['posted', 'draft', 'unbooked', 'mismatch'] as $k)
                <dt class="text-(--color-ink-muted)">{{ __('service::field.claim_books_is.'.$k) }}</dt>
                <dd class="text-end tabular-nums" data-claim-books-{{ $k }}>{{ \App\Core\Support\Money::format($books[$k]) }}</dd>
            @endforeach
        </dl>
        @if ($books['unbooked_jobs'] > 0 && $moneyAccounts !== [])
            <form method="POST" action="{{ route('service.claim.book') }}" class="flex flex-wrap items-end gap-2" data-claim-book>
                @csrf
                <div class="w-64"><x-ui.select name="money_account_id" :label="__('service::field.claim_book_account')" :options="$moneyAccounts" placeholder="—" /></div>
                <x-ui.button type="submit" tone="secondary">{{ __('service::field.claim_book', ['n' => $books['unbooked_jobs']]) }}</x-ui.button>
                @error('money_account_id')<p class="w-full text-sm text-(--color-danger)">{{ $message }}</p>@enderror
            </form>
        @endif
    </section>

    <x-ui.filter-layout :filters="$facetPanel" form="list-form">
    <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
        <form id="list-form" method="GET" class="contents">
            <x-ui.toolbar :title="__('service::menu.warranty_claims')" :count="(string) $jobs->total()" :columns="$columns" :facets="$facetPanel" />
        </form>
        <x-ui.table :row-menu="fn ($j) => \App\Modules\Service\Support\ServiceRowMenu::job($j, [
                        $j->claimVoucher ? ['label' => __('service::field.claim_voucher'), 'icon' => 'eye', 'url' => route('accounts.voucher.show', ['voucher' => $j->claimVoucher->id])] : null,
                    ])" :empty="__('service::message.no_claims')" :rows="$jobs" :compact="\App\Core\Support\Ui::compact()" :columns="$columns" :grand="$grand ?? []" />
        <x-ui.list-totals :rows="$jobs" :grand="$grand ?? []" :columns="$columns" />
        <x-ui.pager :rows="$jobs" />
    </div>
    </x-ui.filter-layout>
</x-layouts.app>
