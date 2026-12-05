{{--
    ⭐ জমা ব্যাংকের সাথে মেলানো — নমুনা v4-এর পর্দা ১৬ (মালিক "ok", ৫ ডিসেম্বর ২০২৬)।

    ⓘ মাথায়: শিরোনাম (ⓘ) · ব্যাংকের ট্যাব (সময়সহ) · "⤒ বিবরণী আনুন (CSV/Excel)"; তারপর দুই পাশ — বাঁয়ে SR-এর দাবি, ডানে ব্যাংকের সারি;
      নিচে দাবি মোট · মিলেছে · প্রস্তাব · এখনো মেলেনি (বড়), আর "সব প্রস্তাব নিশ্চিত করুন (n টা)"।
    ⓘ দাবির জোড়া: ✓ মিলেছে · প্রস্তাব → সারি n · বিবরণীতে নেই · মেলেনি · n দিন (৩ দিনের বেশি হলে লাল)।
      সারির জোড়া: ✓ ডিস্ট্রিবিউটর · এই মডিউলের নয় · "নিশ্চিত করুন" (প্রস্তাব) · "হাতে জোড়া…" (একই টাকার খোলা দাবি থেকে বাছা)।
--}}
@php
    use App\Core\Support\Money;
    use Illuminate\Support\HtmlString;
    $headingTag = \App\Core\Support\PageHeading::tag();
    // ব্যাজের টিন্টেড জোড়া — পুরো টোকেন-নাম লেখা, যাতে থিমের পাহারা প্রতিটা দেখতে পায় (জোড়া নাম চলবে না)
    $tint = [
        'success' => 'background:var(--color-badge-success-bg);color:var(--color-badge-success-ink)',
        'pending' => 'background:var(--color-badge-pending-bg);color:var(--color-badge-pending-ink)',
        'danger' => 'background:var(--color-badge-danger-bg);color:var(--color-badge-danger-ink)',
        'warning' => 'background:var(--color-badge-warning-bg);color:var(--color-badge-warning-ink)',
        'draft' => 'background:var(--color-badge-draft-bg);color:var(--color-badge-draft-ink)',
    ];
    $chip = fn (string $tone, string $text) => '<span class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold" style="'.$tint[$tone].'">'.e($text).'</span>';
    $range = $from->format('d').'–'.$to->format('d-m-Y');
    $tabs = array_map(fn (string $b) => ['key' => $b, 'label' => $b.($b === $bank ? ' · '.$range : ''),
        'url' => route('sales_intel.reconcile.index', ['bank' => $b, 'from' => $from->toDateString(), 'to' => $to->toDateString()]), 'active' => $b === $bank], $banks);
    $late = \App\Modules\SalesIntel\Http\Controllers\CollectionController::LATE_AFTER_DAYS;
    $claimState = function (\App\Modules\SalesIntel\Models\Entry $e) use ($chip, $proposedEntries, $lineNo, $late) {
        if ($e->getAttribute('match_status') === 'matched') {
            return new HtmlString($chip('success', '✓ '.__('sales_intel::reconcile.matched')));
        }
        if (isset($proposedEntries[$e->id])) {
            return new HtmlString($chip('pending', __('sales_intel::reconcile.proposed_to', ['n' => $lineNo[$proposedEntries[$e->id]] ?? '?'])));
        }
        $days = (int) $e->entry_date->diffInDays(now()->startOfDay());

        return new HtmlString($days > $late
            ? $chip('danger', __('sales_intel::reconcile.unmatched_days', ['n' => $days]))
            : $chip('draft', __('sales_intel::reconcile.not_on_statement')));
    };
    $claimColumns = [
        ['key' => 'claim', 'label' => __('sales_intel::reconcile.col_claim'), 'render' => fn ($e) => $e->entry_date->format('d-m').' · '.($e->distributor?->name ?? '—')],
        ['key' => 'reference', 'label' => __('sales_intel::field.reference'), 'width' => '9rem',
         'render' => fn ($e) => new HtmlString('<span translate="no">'.e($e->reference ?: __('sales_intel::message.method.'.$e->getAttribute('method'))).'</span>')],
        ['key' => 'amount', 'label' => __('sales_intel::field.amount'), 'numeric' => true, 'width' => '9rem', 'total' => 'money', 'raw' => fn ($e) => (string) $e->net_amount,
         'render' => fn ($e) => new HtmlString('<a class="text-(--color-link) hover:underline" href="'.e(route('sales_intel.entries.show', $e->id)).'">৳'.e(Money::format($e->net_amount)).'</a>')],
        ['key' => 'pair', 'label' => __('sales_intel::reconcile.col_pair'), 'width' => '11rem', 'render' => $claimState],
    ];
    // ⓘ সারির জোড়ার ঘর আলাদা ব্লেডে — প্রতিটা ফর্মে আসল @csrf (`_once` আর `_branch`সহ)
    $lineState = fn (\App\Modules\SalesIntel\Models\BankLine $l) => new HtmlString(view('sales_intel::reconcile.partials.line-pair',
        ['line' => $l, 'tint' => $tint, 'proposals' => $proposals, 'openClaims' => $openClaims, 'canMatch' => $canMatch])->render());
    $lineColumns = [
        ['key' => 'no', 'label' => __('sales_intel::reconcile.col_line'), 'width' => '7rem', 'render' => fn ($l) => ($lineNo[$l->id] ?? '?').' · '.$l->txn_date->format('d-m')],
        ['key' => 'description', 'label' => __('sales_intel::reconcile.col_description'), 'render' => fn ($l) => new HtmlString('<span translate="no">'.e($l->description).'</span>')],
        ['key' => 'amount', 'label' => __('sales_intel::reconcile.col_credit'), 'numeric' => true, 'width' => '9rem', 'total' => 'money', 'render' => fn ($l) => '৳'.Money::format($l->amount)],
        ['key' => 'pair', 'label' => __('sales_intel::reconcile.col_pair'), 'width' => '11rem', 'render' => $lineState],
    ];
    $proposalCount = count($proposals);
@endphp

<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('sales_intel::menu.reconcile') }}</x-slot:title>

    <div class="space-y-4">
        <div class="flex flex-wrap items-center gap-3">
            <{{ $headingTag }} data-page-title class="text-xl font-bold text-(--color-ink)">
                {{ __('sales_intel::menu.reconcile') }} <x-ui.page-info :text="__('sales_intel::reconcile.info')" />
            </{{ $headingTag }}>
            @if ($banks !== [])
                <x-ui.list-tabs :tabs="$tabs" :label="__('sales_intel::reconcile.banks')" />
            @endif
            <form method="GET" class="ms-auto flex flex-wrap items-end gap-2" data-reconcile-period>
                @if ($bank)<input type="hidden" name="bank" value="{{ $bank }}">@endif
                <x-ui.field name="from" type="date" :label="__('sales_intel::reconcile.from')" :value="$from->toDateString()" />
                <x-ui.field name="to" type="date" :label="__('sales_intel::reconcile.to')" :value="$to->toDateString()" />
                <x-ui.button type="submit" tone="secondary">{{ __('sales_intel::action.show') }}</x-ui.button>
            </form>
            @if ($canMatch)
                <x-ui.button tone="secondary" :href="route('sales_intel.reconcile.index', array_filter(['bank' => $bank, 'from' => $from->toDateString(), 'to' => $to->toDateString(), 'import' => 1]))">
                    <span aria-hidden="true">⤒</span> {{ __('sales_intel::reconcile.import') }}
                </x-ui.button>
            @endif
        </div>

        @if (session('saved'))
            <div role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-sm text-(--color-badge-success-ink)">{{ session('saved') }}</div>
        @endif
        <x-ui.errors />

        @if ($canMatch && (request()->boolean('import') || $errors->has('file') || $errors->has('bank_name')))
            <form method="POST" action="{{ route('sales_intel.reconcile.import') }}" enctype="multipart/form-data" data-statement-import
                  class="flex flex-wrap items-end gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                @csrf
                <x-ui.field name="bank_name" :label="__('sales_intel::field.bank')" :value="old('bank_name', $bank)" required />
                <div class="text-sm">
                    <span class="mb-1 block font-medium">{{ __('sales_intel::reconcile.import') }}</span>
                    <x-ui.file-input name="file" accept=".csv,text/csv" required />
                    <span class="mt-1 block text-2xs text-(--color-ink-muted)">{{ __('sales_intel::reconcile.import_hint') }}</span>
                </div>
                <x-ui.button type="submit" tone="primary">{{ __('sales_intel::reconcile.import_go') }}</x-ui.button>
            </form>
        @endif

        <div class="grid gap-4 xl:grid-cols-2">
            <div data-boxed data-claims class="min-w-0 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
                <x-ui.toolbar :title="__('sales_intel::reconcile.claims')" :columns="$claimColumns" :search="false" :filter="false" :quiet="['bank', 'from', 'to', 'lines', 'import']"
                    :count="trans_choice('sales_intel::reconcile.claim_count', $claims->total(), ['count' => $claims->total()])" />
                <x-ui.table :rows="$claims" :columns="$claimColumns" :grand="['amount' => $totals['all']]" :view-url="fn ($e) => route('sales_intel.entries.show', $e->id)" :compact="true" :empty="__('sales_intel::reconcile.no_claims')" />
                <x-ui.pager :rows="$claims" />
            </div>
            <div data-boxed data-statement class="min-w-0 overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
                <x-ui.toolbar :title="__('sales_intel::reconcile.statement')" :columns="$lineColumns" :search="false" :filter="false" :quiet="['bank', 'from', 'to', 'claims', 'import']"
                    :count="trans_choice('sales_intel::reconcile.line_count', $lines->total(), ['count' => $lines->total()])" />
                <x-ui.table :rows="$lines" :columns="$lineColumns" :grand="['amount' => $lineTotal]" :compact="true" :empty="$bank ? __('sales_intel::reconcile.no_lines') : __('sales_intel::reconcile.no_statement')" />
                <x-ui.pager :rows="$lines" />
            </div>
        </div>

        {{-- ⓘ চার মোট নিচের অবস্থা-সারিতে বসে (list-totals নিজেই সেখানে যায়); বাক্সটা কেবল "সব প্রস্তাব নিশ্চিত করুন"-এর জন্য --}}
        <div data-reconcile-totals>
            <x-ui.list-totals :rows="$claims->total()" :totals="[
                ['label' => __('sales_intel::reconcile.total_all'), 'value' => '৳'.Money::format($totals['all']), 'tone' => 'ink'],
                ['label' => __('sales_intel::reconcile.total_matched'), 'value' => '৳'.Money::format($totals['matched']), 'tone' => 'ok'],
                ['label' => __('sales_intel::reconcile.total_proposed'), 'value' => '৳'.Money::format($totals['proposed']), 'tone' => 'ink'],
                ['label' => __('sales_intel::reconcile.total_open'), 'value' => '৳'.Money::format($totals['open']), 'tone' => 'bad'],
            ]" />
        </div>
        @if ($canMatch && $proposalCount > 0 && $bank)
            <div data-boxed class="flex flex-wrap items-center justify-end gap-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-3">
                <form method="POST" action="{{ route('sales_intel.reconcile.confirm_all') }}" data-confirm-all>
                    @csrf
                    <input type="hidden" name="bank" value="{{ $bank }}">
                    <input type="hidden" name="from" value="{{ $from->toDateString() }}">
                    <input type="hidden" name="to" value="{{ $to->toDateString() }}">
                    <x-ui.button type="submit" tone="primary">{{ __('sales_intel::reconcile.confirm_all', ['count' => $proposalCount]) }}</x-ui.button>
                </form>
            </div>
        @endif
    </div>
</x-layouts.app>
