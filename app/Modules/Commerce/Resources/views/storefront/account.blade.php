{{-- ⭐ D5খ (22 Dec 2026) — ক্রেতার অ্যাকাউন্ট: এই দোকানের নিজের অর্ডার (পেমেন্ট লিংকে খোলে), ঠিকানার খাতা --}}
@extends('commerce::storefront.layout')

@section('page')
    <div class="space-y-4 text-sm">
        @if (session('saved'))
            <p role="status" class="rounded-(--radius-field) bg-(--color-badge-success-bg) px-3 py-2 text-(--color-badge-success-ink)">{{ session('saved') }}</p>
        @endif

        <div class="flex flex-wrap items-center justify-between gap-2">
            <h1 class="text-base font-semibold">{{ __('commerce::account.hello', ['name' => $customer->name()]) }}</h1>
            <div class="flex flex-wrap items-center gap-2">
                {{-- ⭐ গ্যাপ ৩৬ — নিজের তথ্য নামানো --}}
                <a href="{{ route('commerce.account.data', $shop->public_id) }}" class="underline" data-my-data>{{ __('commerce::account.my_data') }}</a>
                <form method="POST" action="{{ route('commerce.account.logout', $shop->public_id) }}">
                    @csrf
                    <x-ui.button type="submit" tone="secondary">{{ __('commerce::account.logout') }}</x-ui.button>
                </form>
            </div>
        </div>

        {{-- ⭐ D6 কনসেন্ট — অফারের খবরে নিজের হ্যাঁ/না (খাতা CRM-এর; থাকলে কেবল) --}}
        {{-- ⭐ গ্যাপ ৫ — প্রতিষ্ঠানের লোকের সীমার বেশি অর্ডার: লোক দেখেন নিজেরগুলো, প্রতিষ্ঠান বা অনুমোদনকারী হ্যাঁ/না বলেন --}}
        @if ($tradeMember || $tradeAsks->isNotEmpty())
            <section data-boxed aria-labelledby="trade-h" class="space-y-2 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 id="trade-h" class="font-semibold">{{ __('commerce::trade.title') }}</h2>
                {{-- ⓘ হ্যাঁ দিলেও অর্ডার না বসলে (মাল নেই, বাকির সীমা, ঘর ভরা) কারণ এখানেই --}}
                @foreach (['trade', 'customer_id', 'qty', 'slot', 'pay_mode'] as $tradeKey)
                    @error($tradeKey)<p role="alert" class="text-sm text-(--color-badge-danger-ink)">{{ $message }}</p>@enderror
                @endforeach
                @if ($tradeMember)
                    <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::trade.you_are', ['name' => $tradeMember->name, 'role' => __('commerce::trade.role.'.$tradeMember->role)]) }}
                        @if ($tradeMember->order_limit !== null && ! $tradeMember->approves()) · {{ __('commerce::trade.your_limit', ['amount' => $shop->currency.' '.\App\Core\Support\Money::format($tradeMember->order_limit, 2)]) }}@endif</p>
                @endif
                @forelse ($tradeAsks as $ask)
                    <article class="border-t border-(--color-border) pt-2 text-sm">
                        <p class="font-medium">{{ $ask->member?->name }} · {{ $ask->created_at?->format('d M Y H:i') }} · <span class="tabular-nums">{{ $shop->currency }} {{ \App\Core\Support\Money::format($ask->total, 2) }}</span>
                            · {{ __('commerce::trade.status.'.$ask->status) }}</p>
                        <ul class="text-(--color-ink-muted)">
                            @foreach ((array) $ask->lines as $l)
                                <li>{{ $tradeNames[(int) $l['product_id']] ?? '#'.$l['product_id'] }} × {{ rtrim(rtrim(\App\Core\Support\Money::round($l['qty'], 4), '0'), '.') }}</li>
                            @endforeach
                        </ul>
                        @if ($ask->status !== 'waiting')
                            <p class="text-(--color-ink-muted)">{{ $ask->decider?->name ?? __('commerce::trade.the_business') }}@if ($ask->decided_note) — {{ $ask->decided_note }}@endif
                                @if ($ask->onlineOrder) · <a href="{{ route('commerce.pay.show', $ask->onlineOrder->pay_token) }}" class="underline">{{ $ask->onlineOrder->salesOrder?->document_no ?? '#'.$ask->onlineOrder->id }}</a>@endif</p>
                        @elseif ($tradeDecides && (int) $ask->member_id !== (int) $tradeMember?->id)
                            <form method="POST" action="{{ route('commerce.account.trade', [$shop->public_id, $ask->id, 'refuse']) }}" class="flex flex-wrap items-end gap-2">
                                @csrf
                                <x-ui.field name="note" :label="__('commerce::trade.note')" maxlength="300" />
                                <x-ui.button type="submit" tone="primary" formaction="{{ route('commerce.account.trade', [$shop->public_id, $ask->id, 'approve']) }}">{{ __('commerce::trade.approve') }}</x-ui.button>
                                <x-ui.button type="submit" tone="secondary">{{ __('commerce::trade.refuse_btn') }}</x-ui.button>
                            </form>
                        @endif
                    </article>
                @empty
                    <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::trade.none_asks') }}</p>
                @endforelse
            </section>
        @endif

        {{-- ⭐ E2 — নিজের চাওয়া দর: দর দেখা যায় দোকান পাঠালে; পাঠানো দরে রাজি / রাজি নই --}}
        @if ($quotes->isNotEmpty())
            <section data-boxed aria-labelledby="quotes-h" class="space-y-2 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 id="quotes-h" class="font-semibold">{{ __('commerce::quote.mine') }}</h2>
                @foreach ($quotes as $row)
                    @php($q = $row['shown'])
                    <article class="border-t border-(--color-border) pt-2 text-sm">
                        <p class="font-medium">{{ ($q ?? $row['ask']->quotation)?->document_no }} · {{ $row['ask']->created_at?->format('d M Y') }}</p>
                        @if ($q)
                            @php($state = $q->effectiveStatus())
                            <ul class="text-(--color-ink-muted)">
                                @foreach ($q->lines as $l)
                                    <li>{{ $l->product?->name_en }} × {{ rtrim(rtrim(\App\Core\Support\Money::round($l->qty, 4), '0'), '.') }} @ {{ \App\Core\Support\Money::format($l->rate, 2) }}</li>
                                @endforeach
                            </ul>
                            <p class="tabular-nums">{{ $shop->currency }} {{ \App\Core\Support\Money::format($q->total, 2) }}
                                · {{ __('sales::quotation.status.'.$state) }}
                                @if ($q->valid_until) · {{ __('commerce::quote.valid_until', ['date' => $q->valid_until->format('d M Y')]) }}@endif</p>
                            {{-- ⭐ abos-64 — আদেশ হলে সেই অর্ডার --}}
                            @if ($row['order'])
                                <p><a href="{{ route('commerce.pay.show', $row['order']->pay_token) }}" class="underline">{{ __('commerce::quote.see_order', ['no' => $row['order']->salesOrder?->document_no]) }}</a></p>
                            @elseif ($state === 'converted')
                                <p>{{ __('commerce::quote.ordered') }}</p>
                            @endif
                            @if ($state === 'sent')
                                <form method="POST" action="{{ route('commerce.account.quote', [$shop->public_id, $row['ask']->id, 'reject']) }}" class="flex flex-wrap items-end gap-2">
                                    @csrf
                                    <x-ui.field name="note" :label="__('commerce::quote.reason')" maxlength="500" />
                                    <x-ui.button type="submit" tone="primary" formaction="{{ route('commerce.account.quote', [$shop->public_id, $row['ask']->id, 'accept']) }}">{{ __('commerce::quote.accept') }}</x-ui.button>
                                    <x-ui.button type="submit" tone="secondary">{{ __('commerce::quote.reject') }}</x-ui.button>
                                </form>
                            @endif
                        @else
                            <p class="text-(--color-ink-muted)">{{ __('commerce::quote.waiting') }}</p>
                        @endif
                    </article>
                @endforeach
            </section>
        @endif
        @include('commerce::storefront.partials.saved-carts') {{-- ⭐ E5 — রাখা কার্ট আর পছন্দের তালিকার শেয়ার --}}
        @if ($offers !== null)
            <section data-boxed aria-labelledby="offers-h" class="space-y-2 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 id="offers-h" class="font-semibold">{{ __('commerce::account.offers') }}</h2>
                @foreach (['sms', 'email'] as $channel)
                    <form method="POST" action="{{ route('commerce.account.offers', $shop->public_id) }}" class="flex flex-wrap items-center gap-3">
                        @csrf
                        <input type="hidden" name="channel" value="{{ $channel }}">
                        <span class="flex-1">{{ __('commerce::account.offers_'.$channel) }} — {{ __('commerce::account.offers_now.'.($offers[$channel] === true ? 'yes' : ($offers[$channel] === false ? 'no' : 'unknown'))) }}</span>
                        @if ($offers[$channel] !== true)
                            <x-ui.button type="submit" name="yes" value="1" tone="secondary">{{ __('commerce::account.offers_yes') }}</x-ui.button>
                        @endif
                        @if ($offers[$channel] !== false)
                            <x-ui.button type="submit" name="yes" value="0" tone="secondary">{{ __('commerce::account.offers_no') }}</x-ui.button>
                        @endif
                    </form>
                @endforeach
            </section>
        @endif

        <section data-boxed class="space-y-2 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="font-semibold">{{ __('commerce::account.orders') }}</h2>
            @error('cancel')<p role="alert" class="text-sm text-(--color-badge-danger-ink)">{{ $message }}</p>@enderror
            @if ($orders->isEmpty())
                <p class="text-(--color-ink-muted)">{{ __('commerce::account.no_orders') }}</p>
            @else
                <table class="ui-grid">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('commerce::payment.order') }}</th>
                            <th scope="col">{{ __('commerce::payment.when') }}</th>
                            <th scope="col">{{ __('commerce::account.state') }}</th>
                            <th scope="col" class="text-end">{{ __('commerce::checkout.total') }}</th>
                            <th scope="col"><span class="sr-only">{{ __('commerce::account.reorder') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($orders as $o)
                            <tr>
                                <td>
                                    @if ($o->pay_token)
                                        <a href="{{ route('commerce.pay.show', $o->pay_token) }}" class="underline">{{ $o->salesOrder?->document_no ?? '#'.$o->id }}</a>@if ($o->buyer_ref) <span class="text-(--color-ink-muted)">· {{ $o->buyer_ref }}</span>@endif
                                    @else
                                        {{ $o->salesOrder?->document_no ?? '#'.$o->id }}
                                    @endif
                                </td>
                                <td class="whitespace-nowrap">{{ $o->created_at?->format('d M Y') }}</td>
                                <td>{{ __('commerce::order.status.'.$o->status->value) }} · {{ __('commerce::order.payment_state.'.$o->payment_state) }}
                                    @include('commerce::storefront.partials.parcel', ['parcels' => $parcels[$o->id] ?? collect(), 'compact' => true])
                                    @if ($o->expected_on && $o->status->value !== 'cancelled')
                                        {{-- ⭐ গ্যাপ ৩৫ --}}
                                        <span class="block text-xs text-(--color-ink-muted)">{{ __('commerce::delivery_promise.label') }}: {{ $o->expected_on->translatedFormat('d M Y') }}</span>
                                    @endif
                                    {{-- ⭐ গ্যাপ ৪৬ — ক্রেতা নিজে ঠিকানা ঠিক করেন --}}
                                    @if (in_array($o->id, $fixable ?? [], true))
                                        @include('commerce::storefront.partials.address-fix', ['order' => $o, 'action' => route('commerce.account.order.address', [$shop->public_id, $o->public_id]), 'phoneEdit' => true])
                                    @endif
                                    {{-- ⭐ গ্যাপ ৩৩ — ক্রেতা নিজে বাতিল --}}
                                    @if (in_array($o->id, $cancellable ?? [], true))
                                        @include('commerce::storefront.partials.buyer-cancel', ['action' => route('commerce.account.order.cancel', [$shop->public_id, $o->public_id])])
                                    @endif
                                </td>
                                <td class="text-end tabular-nums">{{ \App\Core\Support\Money::format(bcadd(\App\Core\Support\Money::of($o->salesOrder?->total), \App\Core\Support\Money::of($o->delivery_charge), 4), 2) }}</td>
                                <td class="text-end">
                                    {{-- ⭐ গ্যাপ ২৪ — নিজের বিল (PDF) --}}
                                    @foreach ($bills[$o->id] ?? [] as $b)
                                        <a href="{{ route('commerce.account.bill', [$shop->public_id, $b->public_id]) }}" class="me-2 underline" target="_blank" rel="noopener">{{ __('commerce::account.bill_pdf', ['no' => $b->document_no]) }}</a>
                                    @endforeach
                                    <a href="{{ route('commerce.storefront.show', [$shop->public_id, 'reorder' => $o->id]) }}" class="underline">{{ __('commerce::account.reorder') }}</a>
                                    {{-- Gap 81: ask for a return on the order's own page --}}
                                    @if ($o->pay_token && in_array($o->id, $returnable ?? [], true))
                                        <a href="{{ route('commerce.pay.show', $o->pay_token) }}#return" class="ms-2 underline" data-return-link>{{ __('commerce::account.return') }}</a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>

        {{-- ⭐ D5ছ — বন্ধু আনুন: নিজের লিংক; নতুন ক্রেতার প্রথম অর্ডার পৌঁছে ফেরতের দিন পেরোলে স্টোর ক্রেডিট --}}
        @if ($invite)
            <section data-boxed class="space-y-2 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 class="font-semibold">{{ __('commerce::referral.invite_title') }}</h2>
                <p class="text-(--color-ink-muted)">{{ __('commerce::referral.invite_note', ['reward' => trim((bccomp(\App\Core\Support\Money::of($shop->referral_reward), '0', 4) === 1 ? $shop->currency.' '.\App\Core\Support\Money::format($shop->referral_reward, 2) : '').(bccomp(\App\Core\Support\Money::of($shop->referral_percent), '0', 4) === 1 ? (bccomp(\App\Core\Support\Money::of($shop->referral_reward), '0', 4) === 1 ? ' + ' : '').\App\Core\Support\Money::quantity($shop->referral_percent, 4).'%' : ''))]) }}</p>
                <label class="block space-y-1">
                    <span class="font-medium">{{ __('commerce::referral.your_link') }}</span>
                    <input type="text" readonly value="{{ $invite }}" class="w-full rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1 font-mono text-xs">
                </label>
                <p class="text-xs text-(--color-ink-muted)">{{ __('commerce::referral.so_far', ['joined' => $referrals->count(), 'rewarded' => $referrals->where('status', 'rewarded')->count(), 'amount' => \App\Core\Support\Money::format($referrals->where('status', 'rewarded')->sum('amount'), 2)]) }}</p>
            </section>
        @endif

        {{-- ⭐ D6ক — হাতে পাওয়া পণ্যের রিভিউ; নিজের রিভিউ আর তার অবস্থা --}}
        @if ($toReview->isNotEmpty() || $myReviews->isNotEmpty())
            <section data-boxed class="space-y-2 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 class="font-semibold">{{ __('commerce::review.mine') }}</h2>
                @error('rating')<p class="text-sm text-(--color-badge-danger-ink)">{{ $message }}</p>@enderror
                @foreach ($toReview as $p)
                    <form method="POST" action="{{ route('commerce.account.review', [$shop->public_id, $p->id]) }}" class="flex flex-wrap items-end gap-2 border-t border-(--color-border) pt-2">
                        @csrf
                        <p class="w-full font-medium">{{ $p->name_en }}</p>
                        <x-ui.select name="rating" :label="__('commerce::review.rating')" placeholder="—" required
                                     :options="collect([5, 4, 3, 2, 1])->mapWithKeys(fn ($r) => [$r => str_repeat('★', $r)])->all()" />
                        <label class="flex grow flex-col text-sm">
                            <span>{{ __('commerce::review.body') }}</span>
                            <textarea name="body" rows="2" maxlength="1000" class="rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-2 py-1"></textarea>
                        </label>
                        <x-ui.button type="submit" tone="primary">{{ __('commerce::review.send') }}</x-ui.button>
                    </form>
                @endforeach
                @foreach ($myReviews as $r)
                    <p class="border-t border-(--color-border) pt-2 text-sm">{{ $r->product?->name_en }} · {{ str_repeat('★', $r->rating) }} · <span class="text-(--color-ink-muted)">{{ __('commerce::review.status.'.$r->status) }}</span></p>
                @endforeach
            </section>
        @endif

        {{-- ⭐ D5ঝ — পছন্দের তালিকা: সরানো; মজুদ ফিরলে একবার SMS --}}
        @if ($wishes->isNotEmpty())
            <section data-boxed class="space-y-2 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 class="font-semibold">{{ __('commerce::wishlist.mine') }}</h2>
                <p class="text-sm text-(--color-ink-muted)">{{ __('commerce::wishlist.notify_note') }}</p>
                {{-- ⭐ রিভিউ (গ্যাপ ৪৭) — দাম কমার SMS আলাদা সম্মতিতে; দোকানে চালু থাকলেই --}}
                @if ($shop->price_drop_sms)
                    @php($alertsOn = $wishes->contains(fn ($w) => $w->price_alert_ok === true))
                    <form method="POST" action="{{ route('commerce.account.wish.price_alerts', $shop->public_id) }}" class="flex flex-wrap items-center gap-2 text-sm" data-price-alerts="{{ $alertsOn ? 'on' : 'off' }}">
                        @csrf
                        <input type="hidden" name="ok" value="{{ $alertsOn ? '0' : '1' }}">
                        <span>{{ __($alertsOn ? 'commerce::wishlist.price_alert_on' : 'commerce::wishlist.price_alert_off') }}</span>
                        <x-ui.button type="submit" tone="secondary">{{ __($alertsOn ? 'commerce::wishlist.price_alert_stop' : 'commerce::wishlist.price_alert_start') }}</x-ui.button>
                    </form>
                @endif
                @foreach ($wishes as $w)
                    <div class="flex flex-wrap items-center justify-between gap-2 border-t border-(--color-border) pt-2">
                        <p>{{ $w->product?->name_en ?? '#'.$w->product_id }}</p>
                        <form method="POST" action="{{ route('commerce.account.wish', [$shop->public_id, $w->product_id]) }}">
                            @csrf
                            <x-ui.button type="submit" tone="secondary">{{ __('commerce::wishlist.remove') }}</x-ui.button>
                        </form>
                    </div>
                @endforeach
            </section>
        @endif

        {{-- ⭐ D5ঙ — নিজের সাবস্ক্রিপশন: থামানো, চালু, একবার বাদ, বন্ধ --}}
        @if ($subscriptions->isNotEmpty())
            <section data-boxed class="space-y-2 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 class="font-semibold">{{ __('commerce::subscription.mine') }}</h2>
                @foreach ($subscriptions as $s)
                    <div class="flex flex-wrap items-start justify-between gap-2 border-t border-(--color-border) pt-2">
                        <p>
                            {{ $s->lines->map(fn ($l) => ($l->product?->name_en ?? '#'.$l->product_id).' × '.\App\Core\Support\Money::quantity($l->qty, 4))->implode(', ') }}<br>
                            <span class="text-(--color-ink-muted)">{{ __('commerce::subscription.every', ['days' => $s->every_days]) }} · {{ __('commerce::subscription.status.'.$s->status) }}@if ($s->status === 'active') · {{ __('commerce::subscription.next') }}: {{ $s->next_on->format('d M Y') }}@endif</span>
                        </p>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($s->status === 'active' ? ['skip', 'pause', 'cancel'] : ['resume', 'cancel'] as $act)
                                <form method="POST" action="{{ route('commerce.account.subscription', [$shop->public_id, $s->id, $act]) }}">
                                    @csrf
                                    <x-ui.button type="submit" :tone="$act === 'cancel' ? 'danger' : 'secondary'">{{ __('commerce::subscription.act.'.$act) }}</x-ui.button>
                                </form>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </section>
        @endif

        <section data-boxed class="space-y-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="font-semibold">{{ __('commerce::account.addresses') }}</h2>
            @foreach ($addresses as $a)
                <div class="flex flex-wrap items-start justify-between gap-2 border-t border-(--color-border) pt-2">
                    <p>
                        <span class="font-medium">{{ $a->label }}</span>@if ($a->is_default) · {{ __('commerce::account.default') }}@endif<br>
                        {{ $a->name }} · {{ $a->phone }}<br>
                        {{ $a->address }}@if ($a->area), {{ $a->area }}@endif
                    </p>
                    <form method="POST" action="{{ route('commerce.account.address.destroy', [$shop->public_id, $a->id]) }}">
                        @csrf
                        @method('DELETE')
                        <x-ui.button type="submit" tone="danger">{{ __('commerce::account.delete') }}</x-ui.button>
                    </form>
                </div>
            @endforeach

            <form method="POST" action="{{ route('commerce.account.address.store', $shop->public_id) }}" class="grid gap-3 border-t border-(--color-border) pt-3 sm:grid-cols-2">
                @csrf
                <x-ui.field name="label" :label="__('commerce::account.label')" required maxlength="40" />
                <x-ui.field name="name" :label="__('commerce::checkout.name')" :value="$customer->name()" required maxlength="120" autocomplete="name" />
                <x-ui.field name="phone" type="tel" :label="__('commerce::checkout.phone')" :value="$customer->phone" required maxlength="20" autocomplete="tel" />
                <x-ui.field name="area" :label="__('commerce::checkout.area')" maxlength="120" />
                <x-ui.field name="address" :label="__('commerce::checkout.address')" required maxlength="500" autocomplete="street-address" />
                <label class="flex items-end gap-2"><input type="checkbox" name="is_default" value="1" class="size-4"> {{ __('commerce::account.make_default') }}</label>
                <div><x-ui.button type="submit" tone="primary">{{ __('commerce::account.add_address') }}</x-ui.button></div>
            </form>
        </section>
    </div>
@endsection
