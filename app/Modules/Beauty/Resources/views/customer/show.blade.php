{{-- ⭐ বিউটির গ্রাহক-পাতা — মালিকের নমুনা B0 ট্যাব ৬ (প্রোফাইল, আগাম, তালাবন্ধ গোপন অংশ, সময়রেখা) আর ট্যাব ৮ (রঙের ফর্মুলা, পরিবার, ওয়ালেট); উৎস [[BeautyProfileCard::card()]] --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ $card['customer']['name'] }}</x-slot:title>

    {{-- ⓘ "⋯" — গ্রাহকের মূল পাতা (সম্পাদনা আর ইতিহাস সেখানে) · প্যাকেজ বিক্রি · ছাপা (Tab2-এর House-Rules, CO ২০ ডিসেম্বর) --}}
    <x-ui.page-header :title="$card['customer']['name']" :subtitle="__('beauty::guest.one_profile')" :more="array_values(array_filter([
        auth()->user()?->can('customer.view') && \Illuminate\Support\Facades\Route::has('customer.show') ? ['label' => __('beauty::list.crm.open_customer'), 'url' => route('customer.show', $customer->id), 'icon' => 'edit', 'peek' => false] : null,
        auth()->user()?->can('beauty.package.sell') || auth()->user()?->can('beauty.membership.sell') ? ['label' => __('beauty::prepaid.sell_title'), 'url' => route('beauty.prepaid.sell', $customer), 'icon' => 'plus'] : null,
        ['label' => __('beauty::list.crm.print'), 'url' => route('beauty.customer.show', [$customer, 'print' => 1]), 'icon' => 'printer', 'blank' => true],
    ]))" />
    @if (request()->boolean('print'))<span hidden data-print-on-load></span>@endif

    @if (session('status')) <p class="mb-3 text-sm text-(--color-success)" data-guest-status>{{ session('status') }}</p> @endif
    <x-ui.errors />

    <div class="grid gap-3 md:grid-cols-3">
        <section data-boxed data-guest-head class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
            <h2 class="mb-2 font-semibold">{{ __('beauty::guest.profile') }}</h2>
            @include('beauty::customer._flags', ['flags' => $flags ?? null])
            <dl class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1">
                <dt class="text-(--color-ink-muted)">{{ __('beauty::guest.phone') }}</dt><dd class="font-mono">{{ $card['customer']['phone'] }}</dd>
                <dt class="text-(--color-ink-muted)">{{ __('beauty::guest.home_branch') }}</dt><dd data-guest-home>{{ $card['home_branch'] ?? '—' }}</dd>
                <dt class="text-(--color-ink-muted)">{{ __('beauty::guest.first_visit') }}</dt><dd>{{ $card['first_visit'] ? \Illuminate\Support\Carbon::parse($card['first_visit'])->format('d/m/Y') : '—' }}</dd>
                <dt class="text-(--color-ink-muted)">{{ __('beauty::guest.visits') }}</dt><dd class="tabular-nums" data-guest-visits>{{ $card['visits'] }}</dd>
                @if (($lifetime ?? null) !== null)
                    <dt class="text-(--color-ink-muted)">{{ __('beauty::report.lifetime_value') }}</dt>
                    <dd class="tabular-nums" data-guest-lifetime>{{ __('beauty::report.lifetime_line', ['value' => \App\Core\Support\Money::format($lifetime['value']), 'visits' => $lifetime['visits'], 'average' => \App\Core\Support\Money::format($lifetime['average'])]) }}</dd>
                @endif
                <dt class="text-(--color-ink-muted)">{{ __('beauty::guest.favourite') }}</dt><dd>{{ $card['favourite_professional'] ?? '—' }}</dd>
                <dt class="text-(--color-ink-muted)">{{ __('beauty::guest.next_visit') }}</dt><dd>{{ $card['next_visit'] ? \Illuminate\Support\Carbon::parse($card['next_visit'])->format('d/m/Y H:i') : '—' }}</dd>
                <dt class="text-(--color-ink-muted)">{{ __('beauty::guest.preferences') }}</dt><dd>{{ $card['preferences'] ?? '—' }}</dd>
            </dl>
        </section>

        <section data-boxed data-guest-prepaid class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
            <h2 class="mb-2 font-semibold">{{ __('beauty::guest.prepaid') }}</h2>
            <ul class="space-y-1">
                @forelse ($card['prepaid']['items'] as $p)
                    <li data-guest-holding="{{ $p['kind'] }}">
                        <b>{{ __('beauty::guest.kind.'.$p['kind']) }}</b> {{ $p['label'] }}
                        @if (! $p['own']) <x-ui.badge>{{ __('beauty::guest.family_shared') }}</x-ui.badge> @endif
                        @if ($p['paused_until'] ?? null) <x-ui.badge tone="draft" data-guest-holding-paused>{{ __('beauty::guest.paused_until', ['date' => \Illuminate\Support\Carbon::parse($p['paused_until'])->format('d/m')]) }}</x-ui.badge> @endif
                        <span class="block text-xs text-(--color-ink-muted)">
                            @if ($p['kind'] === 'package') {{ __('beauty::guest.sessions_left', ['left' => $p['units_left'], 'total' => $p['units_total']]) }} · @endif
                            {{ __('beauty::guest.left') }} {{ \App\Core\Support\Money::format($p['left']) }}
                            @if ($p['expires_on']) · {{ __('beauty::guest.until', ['date' => \Illuminate\Support\Carbon::parse($p['expires_on'])->format('d/m/Y')]) }} @endif
                        </span>
                        {{-- ⓘ এই মেয়াদের ফ্রি সেশন, সেবা ধরে — মেয়াদ শেষের তারিখ উপরে --}}
                        @foreach ($p['free'] ?? [] as $f)
                            <span class="block text-xs" data-guest-free="{{ $f['service_id'] }}">{{ __('beauty::guest.free_left', ['service' => $f['name'], 'left' => $f['left'], 'total' => $f['total']]) }}</span>
                        @endforeach
                    </li>
                @empty
                    <li class="text-(--color-ink-muted)">{{ __('beauty::guest.no_prepaid') }}</li>
                @endforelse
                @if (auth()->user()->can('beauty.package.sell') || auth()->user()->can('beauty.membership.sell'))
                    <li><x-ui.button :href="route('beauty.prepaid.sell', $customer)" icon="plus">{{ __('beauty::prepaid.sell_title') }}</x-ui.button></li>
                @endif
                <li>{{ __('beauty::guest.gift_cards') }}: <b data-guest-gift>{{ \App\Core\Support\Money::format($card['prepaid']['gift_cards']) }}</b></li>
                <li>{{ __('beauty::guest.points') }}: <b data-guest-points>{{ str_contains((string) $card['prepaid']['points'], '.') ? rtrim(rtrim((string) $card['prepaid']['points'], '0'), '.') : $card['prepaid']['points'] }}</b> <span class="text-xs text-(--color-ink-muted)">({{ \App\Core\Support\Money::format($card['prepaid']['points_worth']) }})</span></li>
            </ul>
        </section>

        @if (($memberships ?? collect())->isNotEmpty())
            <section data-boxed data-guest-memberships class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
                <h2 class="mb-2 font-semibold">{{ __('beauty::prepaid.memberships') }}</h2>
                <ul class="space-y-2">
                    @foreach ($memberships as $m)
                        <li data-guest-membership="{{ $m->public_id }}">
                            <span class="block">{{ __('beauty::guest.until', ['date' => $m->ends_on->format('d/m/Y')]) }}
                                @if ($m->state === 'frozen') <x-ui.badge tone="draft">{{ __('beauty::prepaid.frozen_until', ['date' => $m->frozen_until?->format('d/m/Y')]) }}</x-ui.badge> @endif
                            </span>
                            @can('beauty.membership.sell')
                                @if ($m->state === 'frozen')
                                    <form method="POST" action="{{ route('beauty.customer.membership.unfreeze', [$customer, $m->public_id]) }}">
                                        @csrf
                                        <x-ui.button type="submit" tone="ghost">{{ __('beauty::prepaid.unfreeze') }}</x-ui.button>
                                    </form>
                                @else
                                    <form method="POST" action="{{ route('beauty.customer.membership.freeze', [$customer, $m->public_id]) }}" class="flex items-end gap-2">
                                        @csrf
                                        <x-ui.field name="days" :id="'freeze-days-'.$m->public_id" type="number" :label="__('beauty::prepaid.freeze_days')" />
                                        <x-ui.button type="submit">{{ __('beauty::prepaid.freeze') }}</x-ui.button>
                                    </form>
                                @endif
                            @endcan
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        {{-- ⭐ কে নিয়ে এলেন, আর ইনি কতজনকে এনেছেন (পরিকল্পনার সারি ৪৫; [[\App\Modules\Beauty\Customers\GuestReferrals]]) --}}
        @isset($referral)
            <section data-boxed data-guest-referral class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
                <h2 class="mb-2 font-semibold">{{ __('beauty::guest.referral.title') }}</h2>
                <dl class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1">
                    <dt class="text-(--color-ink-muted)">{{ __('beauty::guest.referral.by') }}</dt>
                    <dd data-guest-referred-by>
                        @if ($referral['by'] !== null)
                            <a href="{{ route('beauty.customer.show', $referral['by']->public_id) }}" class="underline">{{ $referral['by']->name() }}</a>
                        @else
                            —
                        @endif
                    </dd>
                    <dt class="text-(--color-ink-muted)">{{ __('beauty::guest.referral.brought') }}</dt>
                    <dd class="tabular-nums" data-guest-brought>{{ $referral['brought'] }} · {{ __('beauty::guest.referral.earned') }} {{ \App\Core\Support\Money::format($referral['earned']) }}</dd>
                    @if (($referral['welcome'] ?? null) !== null)
                        <dt class="text-(--color-ink-muted)">{{ __('beauty::guest.referral.welcome') }}</dt>
                        <dd class="font-mono" data-guest-welcome>{{ $referral['welcome'] }} <span class="block font-sans text-xs text-(--color-ink-muted)">{{ __('beauty::guest.referral.welcome_hint') }}</span></dd>
                    @endif
                </dl>
                @if ($referral['by'] === null)
                    @can('customer.update')
                        <form method="POST" action="{{ route('beauty.customer.referrer', $customer) }}" class="mt-2 flex items-end gap-2" data-guest-referrer-form>
                            @csrf
                            <x-ui.field name="referrer_phone" id="referrer-phone" type="tel" :label="__('beauty::guest.referral.phone')" />
                            <x-ui.button type="submit">{{ __('beauty::guest.referral.save') }}</x-ui.button>
                        </form>
                        <p class="mt-1 text-xs text-(--color-ink-muted)">{{ __('beauty::guest.referral.hint') }}</p>
                    @endcan
                @endif
            </section>
        @endisset

        <section data-boxed data-guest-sensitive class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
            <h2 class="mb-2 font-semibold">🔒 {{ __('beauty::guest.sensitive') }}</h2>
            @if ($card['sensitive']['locked'])
                <p class="text-(--color-ink-muted)" data-guest-locked>{{ __('beauty::guest.locked') }}</p>
            @else
                <dl class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1">
                    <dt class="text-(--color-ink-muted)">{{ __('beauty::guest.allergies') }}</dt><dd data-guest-allergies>{{ $card['sensitive']['allergies'] ?? '—' }}</dd>
                    <dt class="text-(--color-ink-muted)">{{ __('beauty::guest.patch_test') }}</dt>
                    <dd>{{ $card['sensitive']['patch_test_on'] ? \Illuminate\Support\Carbon::parse($card['sensitive']['patch_test_on'])->format('d/m/Y') : '—' }}
                        @if ($card['sensitive']['patch_test_result']) · {{ __('beauty::guest.patch.'.$card['sensitive']['patch_test_result']) }} @endif</dd>
                    <dt class="text-(--color-ink-muted)">{{ __('beauty::guest.note') }}</dt><dd>{{ $card['sensitive']['note'] ?? '—' }}</dd>
                </dl>
                <p class="mt-2 text-xs text-(--color-ink-muted)">{{ __('beauty::guest.logged') }}</p>
            @endif
            <h3 class="mt-3 mb-1 font-semibold">{{ __('beauty::guest.consents') }}</h3>
            <ul class="space-y-1">
                @foreach ($card['consents'] as $channel => $yes)
                    <li class="flex items-center justify-between gap-2" data-guest-consent="{{ $channel }}">
                        <span>{{ __('beauty::guest.channel.'.$channel) }}: <x-ui.badge :tone="$yes ? 'success' : 'draft'">{{ $yes ? __('beauty::guest.yes') : __('beauty::guest.no') }}</x-ui.badge></span>
                        @can('beauty.appointment.update')
                            <form method="POST" action="{{ route('beauty.customer.consent', $customer) }}">
                                @csrf
                                <input type="hidden" name="channel" value="{{ $channel }}">
                                <input type="hidden" name="granted" value="{{ $yes ? 0 : 1 }}">
                                <x-ui.button type="submit">{{ $yes ? __('beauty::guest.withdraw') : __('beauty::guest.agree') }}</x-ui.button>
                            </form>
                        @endcan
                    </li>
                @endforeach
            </ul>
        </section>
    </div>

    <div class="mt-3 grid gap-3 md:grid-cols-2">
        <section data-boxed data-guest-formulas class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
            <h2 class="mb-1 font-semibold">{{ __('beauty::guest.formulas') }}</h2>
            <p class="mb-2 text-xs text-(--color-ink-muted)">{{ __('beauty::guest.formulas_hint') }}</p>
            <ul class="mb-3 divide-y divide-(--color-border)">
                @forelse ($card['formulas'] as $f)
                    <li class="py-1" data-guest-formula>
                        <b>{{ \Illuminate\Support\Carbon::parse($f['done_on'])->format('d/m/Y') }}</b> @if ($f['professional']) · {{ $f['professional'] }} @endif
                        <span class="block">{{ $f['shades'] }} @if ($f['shade_grams']) · {{ $f['shade_grams'] }} g @endif
                            @if ($f['developer_percent']) · {{ __('beauty::guest.developer') }} {{ $f['developer_percent'] }}% @if ($f['developer_grams']) {{ $f['developer_grams'] }} g @endif @endif
                            @if ($f['processing_minutes']) · {{ __('beauty::guest.minutes', ['n' => $f['processing_minutes']]) }} @endif</span>
                        @if ($f['note']) <span class="block text-xs text-(--color-ink-muted)">{{ $f['note'] }}</span> @endif
                    </li>
                @empty
                    <li class="py-1 text-(--color-ink-muted)">{{ __('beauty::guest.no_formula') }}</li>
                @endforelse
            </ul>
            @can('beauty.appointment.update')
                <form method="POST" action="{{ route('beauty.customer.formula', $customer) }}" class="grid gap-2 sm:grid-cols-2" data-guest-formula-form>
                    @csrf
                    <x-ui.field name="shades" :label="__('beauty::guest.shades')" required />
                    <x-ui.field name="shade_grams" :label="__('beauty::guest.shade_grams')" numeric />
                    <x-ui.field name="developer_percent" :label="__('beauty::guest.developer_percent')" numeric />
                    <x-ui.field name="developer_grams" :label="__('beauty::guest.developer_grams')" numeric />
                    <x-ui.field name="processing_minutes" :label="__('beauty::guest.processing_minutes')" numeric />
                    <x-ui.select name="professional_id" id="formula-professional" :label="__('beauty::guest.who')" :options="$professionals" :placeholder="'—'" />
                    <x-ui.field name="note" id="formula-note" :label="__('beauty::guest.note')" />
                    <div class="flex items-end"><x-ui.button type="submit" tone="primary">{{ __('beauty::guest.add_formula') }}</x-ui.button></div>
                </form>
            @endcan
        </section>

        <section data-boxed data-guest-family class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
            <h2 class="mb-2 font-semibold">{{ __('beauty::guest.family') }}</h2>
            <ul class="mb-3 divide-y divide-(--color-border)">
                @forelse ($card['family'] as $m)
                    <li class="flex items-center justify-between gap-2 py-1" data-guest-member>
                        <span>{{ $m['name'] }} @if ($m['relation']) · {{ $m['relation'] }} @endif
                            <span class="text-xs text-(--color-ink-muted)">{{ __('beauty::guest.role.'.$m['role']) }} · {{ $m['may_use'] ? __('beauty::guest.may_use') : __('beauty::guest.may_not_use') }}</span></span>
                        @can('beauty.customer.family')
                            @if (filled($m['public_id'] ?? null))
                                <form method="POST" data-confirm="{{ __('core.sure.remove') }}" action="{{ route('beauty.customer.unfamily', [$customer, $m['public_id']]) }}">
                                    @csrf @method('DELETE')
                                    <x-ui.button type="submit">{{ __('beauty::guest.remove') }}</x-ui.button>
                                </form>
                            @endif
                        @endcan
                    </li>
                @empty
                    <li class="py-1 text-(--color-ink-muted)">{{ __('beauty::guest.no_family') }}</li>
                @endforelse
            </ul>
            @can('beauty.customer.family')
                <form method="POST" action="{{ route('beauty.customer.family', $customer) }}" class="grid gap-2 sm:grid-cols-3" data-guest-family-form>
                    @csrf
                    <x-ui.field name="member_phone" :label="__('beauty::guest.member_phone')" required />
                    <x-ui.field name="relation" :label="__('beauty::guest.relation')" />
                    <label class="flex items-end gap-2"><input type="checkbox" name="may_use" value="1" checked> {{ __('beauty::guest.may_use') }}</label>
                    <div><x-ui.button type="submit" tone="primary">{{ __('beauty::guest.add_member') }}</x-ui.button></div>
                </form>
            @endcan
        </section>
    </div>

    <div class="mt-3 grid gap-3 md:grid-cols-2">
        <section data-boxed data-guest-timeline class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
            <h2 class="mb-2 font-semibold">{{ __('beauty::guest.timeline') }}</h2>
            <ul class="divide-y divide-(--color-border)">
                @forelse ($card['timeline'] as $t)
                    <li class="py-1" data-guest-visit>
                        <b>{{ \Illuminate\Support\Carbon::parse($t['at'])->format('d/m/Y') }}</b> @if ($t['branch']) · {{ $t['branch'] }} @endif
                        <span class="block">{{ implode(' + ', $t['services']) ?: '—' }} @if ($t['professionals']) · {{ implode(', ', $t['professionals']) }} @endif</span>
                        @foreach ($t['notes'] ?? [] as $n) <span class="block text-(--color-ink-muted)" data-guest-visit-note>📝 {{ $n }}</span> @endforeach
                        @if (($t['photos'] ?? []) !== [])
                            <span class="mt-1 flex flex-wrap gap-1" data-guest-visit-photos>
                                @foreach ($t['photos'] as $p)
                                    <a href="{{ route('beauty.visit.photo.show', $p['id']) }}" target="_blank"><img src="{{ route('beauty.visit.photo.show', $p['id']) }}" alt="{{ __('beauty::foh.visit.side_is.'.$p['side']) }}" loading="lazy" class="size-12 rounded-(--radius-field) border border-(--color-border) object-cover"></a>
                                @endforeach
                            </span>
                        @endif
                    </li>
                @empty
                    <li class="py-1 text-(--color-ink-muted)">{{ __('beauty::guest.no_visits') }}</li>
                @endforelse
            </ul>
        </section>

        <section data-boxed class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
            @can('beauty.appointment.update')
                <h2 class="mb-2 font-semibold">{{ __('beauty::guest.edit_preferences') }}</h2>
                <form method="POST" action="{{ route('beauty.customer.preferences', $customer) }}" class="mb-4 grid gap-2" data-guest-preferences-form>
                    @csrf
                    <x-ui.field name="preferences" :label="__('beauty::guest.preferences')" :value="$card['preferences']" />
                    <x-ui.field name="anniversary_on" type="date" :label="__('beauty::retention.anniversary')" :value="$anniversary" />
                    <x-ui.select name="favourite_professional_id" id="favourite-professional" :label="__('beauty::guest.favourite')" :options="$professionals" :placeholder="'—'" />
                    <div><x-ui.button type="submit">{{ __('beauty::guest.save') }}</x-ui.button></div>
                </form>
            @endcan
            @can('beauty.consent.view_sensitive')
                <h2 class="mb-2 font-semibold">🔒 {{ __('beauty::guest.edit_sensitive') }}</h2>
                <form method="POST" action="{{ route('beauty.customer.sensitive', $customer) }}" class="grid gap-2 sm:grid-cols-2" data-guest-sensitive-form>
                    @csrf
                    <x-ui.field name="allergies" :label="__('beauty::guest.allergies')" :value="$card['sensitive']['allergies'] ?? null" />
                    <x-ui.field name="patch_test_on" type="date" :label="__('beauty::guest.patch_test')" :value="$card['sensitive']['patch_test_on'] ?? null" />
                    <x-ui.select name="patch_test_result" :label="__('beauty::guest.patch_result')" :options="['negative' => __('beauty::guest.patch.negative'), 'positive' => __('beauty::guest.patch.positive')]" :selected="$card['sensitive']['patch_test_result'] ?? null" :placeholder="'—'" />
                    <x-ui.field name="note" id="sensitive-note" :label="__('beauty::guest.note')" :value="$card['sensitive']['note'] ?? null" />
                    <div><x-ui.button type="submit">{{ __('beauty::guest.save') }}</x-ui.button></div>
                </form>
            @endcan
        </section>
    </div>
</x-layouts.app>
