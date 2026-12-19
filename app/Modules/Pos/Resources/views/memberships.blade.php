{{--
    ⭐ সদস্যপদ ও স্তর (মালিক, ১৭ ডিসেম্বর ২০২৬; ১৫ ডিসেম্বরের points+membership নমুনা; [[MembershipController]])।
    উপরে: স্তরের সারি (সীমা · পয়েন্টের গুণ · ছাড় %) । মাঝে: কোন ক্রেতা কোন স্তরে । নিচে: হাতে বদল (সইয়ে) আর অপেক্ষার তালিকা।
    ⓘ Alpine নেই — সাধারণ ফর্ম, তাই CSP-নিরাপদ।
    ⭐ ২০ ডিসেম্বর ২০২৬ (CO): সদস্যের তালিকা নিয়মের ছাঁচে — স্তর/উৎসের ছাঁকনি, খোঁজা, সাজানো, x-ui.table, ⋮ (গ্রাহক, পয়েন্ট, স্তর বদল),
      সর্বমোট কেনা, পাতা; অপেক্ষার তালিকাও x-ui.table। স্তরের সারি বসানোর ছক (builder) আগের মতো।
--}}
@php
    use Illuminate\Support\HtmlString;

    $money = fn ($v) => '৳'.\App\Core\Support\Money::format((string) $v, 0);
    $field = 'rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 font-normal';
    $dot = fn (?string $colour) => '<svg class="mr-1 inline-block size-3 align-middle" viewBox="0 0 12 12" aria-hidden="true"><circle cx="6" cy="6" r="6" fill="'.e($colour ?? \App\Modules\Promotion\Models\MemberTier::DEFAULT_COLOUR).'"/></svg>';
    $memberColumns = [
        ['key' => 'customer', 'label' => __('promotion::tiers.customer'), 'render' => fn ($m) => trim(($m->customer?->code ?? '').' · '.($m->customer?->name() ?? ''), ' ·')],
        ['key' => 'tier', 'label' => __('promotion::tiers.col_code'), 'render' => fn ($m) => new HtmlString('<span class="font-semibold">'.$dot($m->tier?->swatch()).e((string) $m->tier?->name()).'</span>')],
        ['key' => 'spend', 'label' => __('promotion::tiers.col_spend'), 'numeric' => true, 'total' => 'money', 'render' => fn ($m) => $money($m->spend_12m)],
        ['key' => 'source', 'label' => __('promotion::tiers.col_source'), 'render' => fn ($m) => __('promotion::tiers.source_'.$m->source)],
        ['key' => 'since', 'label' => __('promotion::tiers.col_since'), 'render' => fn ($m) => $m->since?->format('d-m-Y')],
    ];
    $memberMenu = function ($m) use ($canManage): array {
        $items = [\App\Core\Support\RowMenu::head((string) $m->customer?->name(), (string) $m->tier?->name()), \App\Core\Support\RowMenu::group('look')];
        if (\Illuminate\Support\Facades\Route::has('customer.show') && auth()->user()?->can('customer.view')) {
            $items[] = ['label' => __('promotion::tiers.open_customer'), 'icon' => 'customer', 'url' => route('customer.show', $m->customer_id), 'peek' => false];
        }
        if (\Illuminate\Support\Facades\Route::has('promotion.loyalty.show') && auth()->user()?->can('promotion.loyalty')) {
            $items[] = ['label' => __('promotion::tiers.open_points'), 'icon' => 'star', 'url' => route('promotion.loyalty.show', $m->customer_id), 'peek' => false];
        }
        if ($canManage && $m->customer) {
            $items[] = \App\Core\Support\RowMenu::group('work');
            $items[] = ['label' => __('promotion::tiers.change_btn'), 'icon' => 'edit', 'url' => route('pos.memberships', ['customer' => $m->customer->code]).'#tier-change', 'peek' => false];
        }

        return $items;
    };
    $changeColumns = [
        ['key' => 'word', 'label' => __('promotion::tiers.word'), 'render' => fn ($c) => $c->drillDocumentNo()],
        ['key' => 'customer', 'label' => __('promotion::tiers.customer'), 'render' => fn ($c) => (string) $c->customer?->name()],
        ['key' => 'from_to', 'label' => __('promotion::tiers.from_to'), 'render' => fn ($c) => ($c->fromTier?->name() ?? '—').' → '.($c->toTier?->name() ?? __('promotion::tiers.auto'))],
        ['key' => 'reason', 'label' => __('promotion::tiers.reason'), 'render' => fn ($c) => (string) $c->reason],
        ['key' => 'asked_by', 'label' => __('promotion::tiers.asked_by'), 'render' => fn ($c) => (string) $c->requester?->name],
        ['key' => 'status', 'label' => __('promotion::tiers.col_status'), 'render' => fn ($c) => __('promotion::tiers.status_'.$c->status)],
    ];
@endphp
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('pos::menu.memberships') }}</x-slot:title>

    <div class="space-y-4" data-memberships>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 data-page-title class="text-xl font-semibold">{{ __('pos::menu.memberships') }}</h1>
                <p class="text-sm text-(--color-ink-muted)">{{ __('promotion::tiers.lead') }}</p>
            </div>
            @if ($canManage)
                <form method="POST" action="{{ route('pos.memberships.recalculate') }}" data-tier-recalc>
                    @csrf
                    <x-ui.button type="submit">{{ __('promotion::tiers.recalc') }}</x-ui.button>
                </form>
            @endif
        </div>

        <x-ui.errors />
        @if (session('status'))
            <p class="rounded-(--radius-card) border border-(--color-success) bg-(--color-surface-card) p-3 text-sm font-semibold text-(--color-success)" role="status">{{ session('status') }}</p>
        @endif

        <section class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-tier-list>
            <h2 class="mb-1 font-semibold">{{ __('promotion::tiers.tiers_h') }}</h2>
            <p class="mb-3 text-xs text-(--color-ink-muted)">{{ __('promotion::tiers.disc_note') }}</p>
            @foreach ($tiers as $t)
                <form id="tier-{{ $t->id }}" method="POST" action="{{ route('pos.memberships.tiers') }}">@csrf<input type="hidden" name="id" value="{{ $t->id }}"></form>
            @endforeach
            <form id="tier-new" method="POST" action="{{ route('pos.memberships.tiers') }}">@csrf</form>
            <div class="overflow-x-auto">
                <table class="ui-grid is-dense w-full text-sm">
                    <thead class="text-left text-(--color-ink-muted)">
                        <tr>
                            <th>{{ __('promotion::tiers.col_code') }}</th>
                            <th>{{ __('promotion::tiers.col_name_bn') }}</th>
                            <th>{{ __('promotion::tiers.col_name_en') }}</th>
                            <th class="text-right">{{ __('promotion::tiers.col_min') }}</th>
                            <th class="text-right">{{ __('promotion::tiers.col_mult') }}</th>
                            <th class="text-right">{{ __('promotion::tiers.col_disc') }}</th>
                            <th>{{ __('promotion::tiers.col_colour') }}</th>
                            <th class="text-right">{{ __('promotion::tiers.col_members') }}</th>
                            <th>{{ __('promotion::tiers.col_active') }}</th>
                            @if ($canManage)<th></th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($tiers as $t)
                            @php($f = 'tier-'.$t->id)
                            <tr class="border-t border-(--color-border)" data-tier-row="{{ $t->code }}">
                                @if ($canManage)
                                    <td><input form="{{ $f }}" name="code" value="{{ $t->code }}" maxlength="20" required class="{{ $field }} w-24 uppercase" aria-label="{{ __('promotion::tiers.col_code') }}"></td>
                                    <td><input form="{{ $f }}" name="name_bn" value="{{ $t->name_bn }}" maxlength="60" class="{{ $field }} w-32" aria-label="{{ __('promotion::tiers.col_name_bn') }}"></td>
                                    <td><input form="{{ $f }}" name="name_en" value="{{ $t->name_en }}" maxlength="60" required class="{{ $field }} w-32" aria-label="{{ __('promotion::tiers.col_name_en') }}"></td>
                                    <td class="text-right"><input form="{{ $f }}" name="min_spend" type="number" min="0" step="1" value="{{ str_replace(',', '', \App\Core\Support\Money::quantity((string) $t->min_spend, 2)) }}" required class="{{ $field }} w-28 text-right tabular-nums" aria-label="{{ __('promotion::tiers.col_min') }}"></td>
                                    <td class="text-right"><input form="{{ $f }}" name="points_multiplier" type="number" min="0" step="0.01" value="{{ str_replace(',', '', \App\Core\Support\Money::quantity((string) $t->points_multiplier, 2)) }}" required class="{{ $field }} w-20 text-right tabular-nums" aria-label="{{ __('promotion::tiers.col_mult') }}"></td>
                                    <td class="text-right"><input form="{{ $f }}" name="discount_percent" type="number" min="0" max="100" step="0.01" value="{{ str_replace(',', '', \App\Core\Support\Money::quantity((string) $t->discount_percent, 2)) }}" class="{{ $field }} w-20 text-right tabular-nums" aria-label="{{ __('promotion::tiers.col_disc') }}"></td>
                                    <td><input form="{{ $f }}" name="colour" type="color" value="{{ $t->swatch() }}" class="h-8 w-10" aria-label="{{ __('promotion::tiers.col_colour') }}"></td>
                                    <td class="text-right tabular-nums">{{ (int) ($counts[$t->id] ?? 0) }}</td>
                                    <td><input form="{{ $f }}" type="checkbox" name="is_active" value="1" @checked($t->is_active) aria-label="{{ __('promotion::tiers.col_active') }}"></td>
                                    <td><x-ui.button type="submit" form="{{ $f }}" tone="primary">{{ __('promotion::tiers.save') }}</x-ui.button></td>
                                @else
                                    <td class="font-semibold"><svg class="mr-1 inline-block size-3 align-middle" viewBox="0 0 12 12" aria-hidden="true"><circle cx="6" cy="6" r="6" fill="{{ $t->swatch() }}"/></svg>{{ $t->code }}</td>
                                    <td>{{ $t->name_bn }}</td>
                                    <td>{{ $t->name_en }}</td>
                                    <td class="text-right tabular-nums">{{ $money($t->min_spend) }}</td>
                                    <td class="text-right tabular-nums">×{{ \App\Core\Support\Money::quantity((string) $t->points_multiplier, 2) }}</td>
                                    <td class="text-right tabular-nums">{{ \App\Core\Support\Money::quantity((string) $t->discount_percent, 2) }}%</td>
                                    <td></td>
                                    <td class="text-right tabular-nums">{{ (int) ($counts[$t->id] ?? 0) }}</td>
                                    <td>{{ $t->is_active ? '✓' : '—' }}</td>
                                @endif
                            </tr>
                        @endforeach
                        @if ($canManage)
                            <tr class="border-t border-(--color-border)" data-tier-new>
                                <td><input form="tier-new" name="code" maxlength="20" required class="{{ $field }} w-24 uppercase" aria-label="{{ __('promotion::tiers.col_code') }}"></td>
                                <td><input form="tier-new" name="name_bn" maxlength="60" class="{{ $field }} w-32" aria-label="{{ __('promotion::tiers.col_name_bn') }}"></td>
                                <td><input form="tier-new" name="name_en" maxlength="60" required class="{{ $field }} w-32" aria-label="{{ __('promotion::tiers.col_name_en') }}"></td>
                                <td class="text-right"><input form="tier-new" name="min_spend" type="number" min="0" step="1" required class="{{ $field }} w-28 text-right" aria-label="{{ __('promotion::tiers.col_min') }}"></td>
                                <td class="text-right"><input form="tier-new" name="points_multiplier" type="number" min="0" step="0.01" value="1" required class="{{ $field }} w-20 text-right" aria-label="{{ __('promotion::tiers.col_mult') }}"></td>
                                <td class="text-right"><input form="tier-new" name="discount_percent" type="number" min="0" max="100" step="0.01" value="0" class="{{ $field }} w-20 text-right" aria-label="{{ __('promotion::tiers.col_disc') }}"></td>
                                <td><input form="tier-new" name="colour" type="color" value="{{ \App\Modules\Promotion\Models\MemberTier::DEFAULT_COLOUR }}" class="h-8 w-10" aria-label="{{ __('promotion::tiers.col_colour') }}"></td>
                                <td></td>
                                <td><input form="tier-new" type="checkbox" name="is_active" value="1" checked aria-label="{{ __('promotion::tiers.col_active') }}"></td>
                                <td><x-ui.button type="submit" form="tier-new" tone="primary">{{ __('promotion::tiers.add') }}</x-ui.button></td>
                            </tr>
                        @endif
                    </tbody>
                </table>
            </div>
        </section>

        <div data-tier-members>
            <x-ui.filter-layout :filters="$filters" form="list-form" :noun="__('promotion::tiers.noun')">
                <div data-boxed class="overflow-hidden rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card)">
                    <form id="list-form" method="GET" class="contents">
                        <x-ui.toolbar :title="__('promotion::tiers.members_h')" :count="(string) $members->total()" :columns="$memberColumns" :search-placeholder="__('promotion::tiers.search')" :facets="$filters"
                            :sort="\App\Core\ListFilter\ListSort::labels(['amount_high', 'amount_low', 'newest', 'oldest'])">
                            @if ($canManage)
                                <x-slot:actions>
                                    <x-ui.button href="#tier-change" tone="primary" icon="plus" data-tier-change-new>{{ __('promotion::tiers.change_btn') }}</x-ui.button>
                                </x-slot:actions>
                            @endif
                        </x-ui.toolbar>
                    </form>
                    <x-ui.table :empty="__('promotion::tiers.none')" :rows="$members" :columns="$memberColumns" :compact="\App\Core\Support\Ui::compact()" :grand="$grand"
                        :row-attributes="fn ($m) => ['data-member-row' => (string) $m->customer?->code]"
                        :row-menu="fn ($m) => view('pos::partials.row-menu', ['items' => $memberMenu($m)])" />
                    <x-ui.list-totals :rows="$members" :grand="$grand" :columns="$memberColumns" />
                    <x-ui.pager :rows="$members" />
                </div>
            </x-ui.filter-layout>
        </div>

        @if ($canManage)
            <section id="tier-change" class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-tier-change>
                <h2 class="font-semibold">{{ __('promotion::tiers.change_h') }}</h2>
                <p class="mb-3 text-xs text-(--color-ink-muted)">{{ __('promotion::tiers.change_lead') }}</p>
                <form method="POST" action="{{ route('pos.memberships.change') }}" class="grid gap-3 sm:grid-cols-4">
                    @csrf
                    <label class="flex flex-col gap-1 text-sm font-medium">{{ __('promotion::tiers.change_customer') }}
                        <input name="customer" value="{{ old('customer', (string) request()->query('customer', '')) }}" required maxlength="40" autocomplete="off" class="{{ $field }}">
                    </label>
                    <label class="flex flex-col gap-1 text-sm font-medium">{{ __('promotion::tiers.change_to') }}
                        <select name="tier_id" class="{{ $field }}">
                            <option value="">{{ __('promotion::tiers.to_auto') }}</option>
                            @foreach ($tiers->where('is_active', true) as $t)
                                <option value="{{ $t->id }}">{{ $t->name() }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="flex flex-col gap-1 text-sm font-medium sm:col-span-2">{{ __('promotion::tiers.reason') }}
                        <input name="reason" value="{{ old('reason') }}" required maxlength="500" class="{{ $field }}">
                    </label>
                    <div class="sm:col-span-4"><x-ui.button type="submit" tone="primary">{{ __('promotion::tiers.change_btn') }}</x-ui.button></div>
                </form>
            </section>
        @endif

        <section class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-tier-changes>
            <h2 class="mb-3 font-semibold">{{ __('promotion::tiers.waiting_h') }}</h2>
            <x-ui.table :empty="__('promotion::tiers.none')" :rows="$changes" :columns="$changeColumns"
                :row-attributes="fn ($c) => ['data-tier-change-row' => $c->status]" />
            <x-ui.list-totals :rows="$changes" :columns="$changeColumns" />
        </section>
    </div>
</x-layouts.app>
