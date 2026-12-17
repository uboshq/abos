{{--
    ⭐ সদস্যপদ ও স্তর (মালিক, ১৭ ডিসেম্বর ২০২৬; ১৫ ডিসেম্বরের points+membership নমুনা; [[MembershipController]])।
    উপরে: স্তরের সারি (সীমা · পয়েন্টের গুণ · ছাড় %) । মাঝে: কোন ক্রেতা কোন স্তরে । নিচে: হাতে বদল (সইয়ে) আর অপেক্ষার তালিকা।
    ⓘ Alpine নেই — সাধারণ ফর্ম, তাই CSP-নিরাপদ।
--}}
@php($money = fn ($v) => '৳'.\App\Core\Support\Money::format((string) $v, 0))
@php($field = 'rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 font-normal')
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
                <table class="w-full text-sm">
                    <thead class="text-left text-(--color-ink-muted)">
                        <tr>
                            <th class="p-2">{{ __('promotion::tiers.col_code') }}</th>
                            <th class="p-2">{{ __('promotion::tiers.col_name_bn') }}</th>
                            <th class="p-2">{{ __('promotion::tiers.col_name_en') }}</th>
                            <th class="p-2 text-right">{{ __('promotion::tiers.col_min') }}</th>
                            <th class="p-2 text-right">{{ __('promotion::tiers.col_mult') }}</th>
                            <th class="p-2 text-right">{{ __('promotion::tiers.col_disc') }}</th>
                            <th class="p-2">{{ __('promotion::tiers.col_colour') }}</th>
                            <th class="p-2 text-right">{{ __('promotion::tiers.col_members') }}</th>
                            <th class="p-2">{{ __('promotion::tiers.col_active') }}</th>
                            @if ($canManage)<th class="p-2"></th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($tiers as $t)
                            @php($f = 'tier-'.$t->id)
                            <tr class="border-t border-(--color-border)" data-tier-row="{{ $t->code }}">
                                @if ($canManage)
                                    <td class="p-2"><input form="{{ $f }}" name="code" value="{{ $t->code }}" maxlength="20" required class="{{ $field }} w-24 uppercase" aria-label="{{ __('promotion::tiers.col_code') }}"></td>
                                    <td class="p-2"><input form="{{ $f }}" name="name_bn" value="{{ $t->name_bn }}" maxlength="60" class="{{ $field }} w-32" aria-label="{{ __('promotion::tiers.col_name_bn') }}"></td>
                                    <td class="p-2"><input form="{{ $f }}" name="name_en" value="{{ $t->name_en }}" maxlength="60" required class="{{ $field }} w-32" aria-label="{{ __('promotion::tiers.col_name_en') }}"></td>
                                    <td class="p-2 text-right"><input form="{{ $f }}" name="min_spend" type="number" min="0" step="1" value="{{ (float) $t->min_spend }}" required class="{{ $field }} w-28 text-right tabular-nums" aria-label="{{ __('promotion::tiers.col_min') }}"></td>
                                    <td class="p-2 text-right"><input form="{{ $f }}" name="points_multiplier" type="number" min="0" step="0.01" value="{{ (float) $t->points_multiplier }}" required class="{{ $field }} w-20 text-right tabular-nums" aria-label="{{ __('promotion::tiers.col_mult') }}"></td>
                                    <td class="p-2 text-right"><input form="{{ $f }}" name="discount_percent" type="number" min="0" max="100" step="0.01" value="{{ (float) $t->discount_percent }}" class="{{ $field }} w-20 text-right tabular-nums" aria-label="{{ __('promotion::tiers.col_disc') }}"></td>
                                    <td class="p-2"><input form="{{ $f }}" name="colour" type="color" value="{{ $t->colour ?: '#94a3b8' }}" class="h-8 w-10" aria-label="{{ __('promotion::tiers.col_colour') }}"></td>
                                    <td class="p-2 text-right tabular-nums">{{ (int) ($counts[$t->id] ?? 0) }}</td>
                                    <td class="p-2"><input form="{{ $f }}" type="checkbox" name="is_active" value="1" @checked($t->is_active) aria-label="{{ __('promotion::tiers.col_active') }}"></td>
                                    <td class="p-2"><x-ui.button type="submit" form="{{ $f }}" tone="primary">{{ __('promotion::tiers.save') }}</x-ui.button></td>
                                @else
                                    <td class="p-2 font-semibold"><svg class="mr-1 inline-block size-3 align-middle" viewBox="0 0 12 12" aria-hidden="true"><circle cx="6" cy="6" r="6" fill="{{ $t->colour ?: '#94a3b8' }}"/></svg>{{ $t->code }}</td>
                                    <td class="p-2">{{ $t->name_bn }}</td>
                                    <td class="p-2">{{ $t->name_en }}</td>
                                    <td class="p-2 text-right tabular-nums">{{ $money($t->min_spend) }}</td>
                                    <td class="p-2 text-right tabular-nums">×{{ (float) $t->points_multiplier }}</td>
                                    <td class="p-2 text-right tabular-nums">{{ (float) $t->discount_percent }}%</td>
                                    <td class="p-2"></td>
                                    <td class="p-2 text-right tabular-nums">{{ (int) ($counts[$t->id] ?? 0) }}</td>
                                    <td class="p-2">{{ $t->is_active ? '✓' : '—' }}</td>
                                @endif
                            </tr>
                        @endforeach
                        @if ($canManage)
                            <tr class="border-t border-(--color-border)" data-tier-new>
                                <td class="p-2"><input form="tier-new" name="code" maxlength="20" required class="{{ $field }} w-24 uppercase" aria-label="{{ __('promotion::tiers.col_code') }}"></td>
                                <td class="p-2"><input form="tier-new" name="name_bn" maxlength="60" class="{{ $field }} w-32" aria-label="{{ __('promotion::tiers.col_name_bn') }}"></td>
                                <td class="p-2"><input form="tier-new" name="name_en" maxlength="60" required class="{{ $field }} w-32" aria-label="{{ __('promotion::tiers.col_name_en') }}"></td>
                                <td class="p-2 text-right"><input form="tier-new" name="min_spend" type="number" min="0" step="1" required class="{{ $field }} w-28 text-right" aria-label="{{ __('promotion::tiers.col_min') }}"></td>
                                <td class="p-2 text-right"><input form="tier-new" name="points_multiplier" type="number" min="0" step="0.01" value="1" required class="{{ $field }} w-20 text-right" aria-label="{{ __('promotion::tiers.col_mult') }}"></td>
                                <td class="p-2 text-right"><input form="tier-new" name="discount_percent" type="number" min="0" max="100" step="0.01" value="0" class="{{ $field }} w-20 text-right" aria-label="{{ __('promotion::tiers.col_disc') }}"></td>
                                <td class="p-2"><input form="tier-new" name="colour" type="color" value="#94a3b8" class="h-8 w-10" aria-label="{{ __('promotion::tiers.col_colour') }}"></td>
                                <td class="p-2"></td>
                                <td class="p-2"><input form="tier-new" type="checkbox" name="is_active" value="1" checked aria-label="{{ __('promotion::tiers.col_active') }}"></td>
                                <td class="p-2"><x-ui.button type="submit" form="tier-new" tone="primary">{{ __('promotion::tiers.add') }}</x-ui.button></td>
                            </tr>
                        @endif
                    </tbody>
                </table>
            </div>
        </section>

        <section class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-tier-members>
            <div class="mb-3 flex flex-wrap items-end justify-between gap-3">
                <h2 class="font-semibold">{{ __('promotion::tiers.members_h') }}</h2>
                <form method="GET" class="flex flex-wrap items-end gap-2">
                    <select name="tier" class="{{ $field }}" aria-label="{{ __('promotion::tiers.col_code') }}">
                        <option value="0">{{ __('promotion::tiers.filter_all') }}</option>
                        @foreach ($tiers as $t)
                            <option value="{{ $t->id }}" @selected($tierId === $t->id)>{{ $t->name() }}</option>
                        @endforeach
                    </select>
                    <input name="q" value="{{ $q }}" placeholder="{{ __('promotion::tiers.search') }}" class="{{ $field }}" aria-label="{{ __('promotion::tiers.search') }}">
                    <x-ui.button type="submit">{{ __('promotion::tiers.filter') }}</x-ui.button>
                </form>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-left text-(--color-ink-muted)">
                        <tr>
                            <th class="p-2">{{ __('promotion::tiers.customer') }}</th>
                            <th class="p-2">{{ __('promotion::tiers.col_code') }}</th>
                            <th class="p-2 text-right">{{ __('promotion::tiers.col_spend') }}</th>
                            <th class="p-2">{{ __('promotion::tiers.col_source') }}</th>
                            <th class="p-2">{{ __('promotion::tiers.col_since') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($members as $m)
                            <tr class="border-t border-(--color-border)" data-member-row>
                                <td class="p-2">{{ $m->customer?->code }} · {{ $m->customer?->name() }}</td>
                                <td class="p-2 font-semibold"><svg class="mr-1 inline-block size-3 align-middle" viewBox="0 0 12 12" aria-hidden="true"><circle cx="6" cy="6" r="6" fill="{{ $m->tier?->colour ?: '#94a3b8' }}"/></svg>{{ $m->tier?->name() }}</td>
                                <td class="p-2 text-right tabular-nums">{{ $money($m->spend_12m) }}</td>
                                <td class="p-2">{{ __('promotion::tiers.source_'.$m->source) }}</td>
                                <td class="p-2 tabular-nums">{{ $m->since?->format('d-m-Y') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="p-3 text-center text-(--color-ink-muted)">{{ __('promotion::tiers.none') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-3">{{ $members->links() }}</div>
        </section>

        @if ($canManage)
            <section class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4" data-tier-change>
                <h2 class="font-semibold">{{ __('promotion::tiers.change_h') }}</h2>
                <p class="mb-3 text-xs text-(--color-ink-muted)">{{ __('promotion::tiers.change_lead') }}</p>
                <form method="POST" action="{{ route('pos.memberships.change') }}" class="grid gap-3 sm:grid-cols-4">
                    @csrf
                    <label class="flex flex-col gap-1 text-sm font-medium">{{ __('promotion::tiers.change_customer') }}
                        <input name="customer" value="{{ old('customer') }}" required maxlength="40" autocomplete="off" class="{{ $field }}">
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
            <table class="w-full text-sm">
                <thead class="text-left text-(--color-ink-muted)">
                    <tr>
                        <th class="p-2">{{ __('promotion::tiers.word') }}</th>
                        <th class="p-2">{{ __('promotion::tiers.customer') }}</th>
                        <th class="p-2">{{ __('promotion::tiers.from_to') }}</th>
                        <th class="p-2">{{ __('promotion::tiers.reason') }}</th>
                        <th class="p-2">{{ __('promotion::tiers.asked_by') }}</th>
                        <th class="p-2">{{ __('promotion::tiers.col_status') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($changes as $c)
                        <tr class="border-t border-(--color-border)" data-tier-change-row="{{ $c->status }}">
                            <td class="p-2 tabular-nums">{{ $c->drillDocumentNo() }}</td>
                            <td class="p-2">{{ $c->customer?->name() }}</td>
                            <td class="p-2">{{ $c->fromTier?->name() ?? '—' }} → {{ $c->toTier?->name() ?? __('promotion::tiers.auto') }}</td>
                            <td class="p-2">{{ $c->reason }}</td>
                            <td class="p-2">{{ $c->requester?->name }}</td>
                            <td class="p-2">{{ __('promotion::tiers.status_'.$c->status) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="p-3 text-center text-(--color-ink-muted)">{{ __('promotion::tiers.none') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>
    </div>
</x-layouts.app>
