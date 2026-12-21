{{-- ⭐ বিউটি — সেবা শেষে বিল (নমুনা B0 ট্যাব ৫; [[CheckoutController]]); টাকা নেওয়া কাউন্টারে, টিপ আলাদা খাতে --}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::foh.checkout.title') }}</x-slot:title>

    <x-ui.page-header :title="__('beauty::foh.checkout.title').' · '.($ticket ? $ticket->token() : __('beauty::foh.today.booking'))" :subtitle="__('beauty::foh.checkout.hint')" />

    @include('beauty::foh._settle-stuck')
    <form method="POST" action="{{ $ticket ? route('beauty.checkout.store', $ticket->public_id) : route('beauty.checkout.booking.store', $booking->public_id) }}" data-beauty-checkout class="space-y-4">
        @csrf
        @if ($booking)
            {{-- ⓘ বুকিংয়ের লাইন নিজে বসে — বদলানো যায় না; দাম বুকিংয়ের ([[BeautyCheckout::billBooking()]]) --}}
            <section data-boxed data-checkout-booking-lines class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
                <h2 class="mb-2 text-sm font-semibold">{{ __('beauty::foh.checkout.services') }}</h2>
                @if (session('status')) <p class="mb-2 text-sm text-(--color-success)" role="status">{{ session('status') }}</p> @endif
                @include('beauty::foh._receipt-link')
                {{-- ⓘ দলের বুকিং — বিল সবার একসাথে, নাকি একজন অতিথির (বাকিরা পরে নিজের বিলে) --}}
                @if (count($guests ?? []) > 1)
                    <div class="mb-2" data-checkout-guest>
                        <x-ui.select name="guest" :label="__('beauty::foh.group.bill_for')" :options="collect($guests)->mapWithKeys(fn ($g) => [$g => $g])->all()"
                                     :selected="old('guest')" :placeholder="__('beauty::foh.group.all_guests')" />
                        @error('guest') <p role="alert" class="mt-1 text-2xs text-(--color-danger)">{{ $message }}</p> @enderror
                    </div>
                @endif
                <ul class="divide-y divide-(--color-border) text-sm">
                    @foreach ($bookingLines as $l)
                        <li class="py-2">
                            <div class="flex justify-between gap-2"><span>@if ($l['guest'] ?? null)<span class="font-medium" data-checkout-line-guest>{{ $l['guest'] }}</span> · @endif{{ $l['service'] }}</span><span class="tabular-nums">৳{{ \App\Core\Support\Money::format($l['price']) }}</span></div>
                            {{-- ⓘ আগাম থেকে — প্যাকেজের এক সেশন বা ওয়ালেটের টাকা; বিলে লাইন শূন্য ([[BeautyCheckout::checkPrepaid()]] — কাটা বিল নিশ্চিত হলে) --}}
                            @if (($l['prepaid'] ?? []) !== [])
                                <div class="mt-1" data-checkout-prepaid="{{ $l['id'] }}">
                                    <x-ui.select :name="'prepaid['.$l['id'].']'" :id="'prepaid-'.$l['id']" :label="__('beauty::prepaid.pay_from')" :options="$l['prepaid']"
                                                 :selected="old('prepaid.'.$l['id'])" :placeholder="__('beauty::prepaid.pay_at_counter')" />
                                </div>
                            @endif
                            @error('prepaid.'.$l['id']) <p role="alert" class="mt-1 text-2xs text-(--color-danger)">{{ $message }}</p> @enderror
                        </li>
                    @endforeach
                </ul>
                @if ($balances)
                    {{-- ⓘ গিফট কার্ড আর পয়েন্ট কাউন্টারের টেন্ডারে কাটে, পয়েন্ট জমাও সেখানে — এখানে কেবল জের দেখানো --}}
                    <p class="mt-2 text-xs text-(--color-ink-muted)" data-checkout-balances>
                        {{ __('beauty::prepaid.at_counter', ['gift' => \App\Core\Support\Money::format($balances['gift_cards']), 'points' => str_contains((string) $balances['points'], '.') ? rtrim(rtrim((string) $balances['points'], '0'), '.') : $balances['points']]) }}
                    </p>
                @endif
                @error('services') <p role="alert" class="mt-1 text-2xs text-(--color-danger)">{{ $message }}</p> @enderror
            </section>
        @else
        <section data-boxed data-checkout-services class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-2 text-sm font-semibold">{{ __('beauty::foh.checkout.services') }}</h2>
            <div class="space-y-2">
                @for ($i = 0; $i < 4; $i++)
                    <div class="grid gap-3 sm:grid-cols-3">
                        <x-ui.select :name="'services['.$i.'][product_id]'" :id="'svc-'.$i" :label="__('beauty::foh.checkout.service')" :options="$services"
                                     :selected="old('services.'.$i.'.product_id')" placeholder="-" />
                        <x-ui.field :name="'services['.$i.'][rate]'" :id="'svc-rate-'.$i" :label="__('beauty::foh.checkout.rate')" inputmode="decimal"
                                    :value="old('services.'.$i.'.rate')" :hint="$i === 0 ? __('beauty::foh.checkout.rate_hint') : null" />
                        <x-ui.select :name="'services['.$i.'][professional_id]'" :id="'svc-by-'.$i" :label="__('beauty::foh.checkout.by')" :options="$professionals"
                                     :selected="old('services.'.$i.'.professional_id')" placeholder="-" />
                    </div>
                @endfor
            </div>
            @error('services') <p role="alert" class="mt-1 text-2xs text-(--color-danger)">{{ $message }}</p> @enderror
        </section>
        @endif

        <section data-boxed data-checkout-products class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-2 text-sm font-semibold">{{ __('beauty::foh.checkout.products') }}</h2>
            <div class="space-y-2">
                @for ($i = 0; $i < 3; $i++)
                    <div @class(['grid gap-3', 'sm:grid-cols-5' => ($productPrepaid ?? []) !== [], 'sm:grid-cols-4' => ($productPrepaid ?? []) === []])>
                        <x-ui.field :name="'products['.$i.'][code]'" :id="'prd-'.$i" :label="__('beauty::foh.checkout.product')" :value="old('products.'.$i.'.code')" />
                        <x-ui.field :name="'products['.$i.'][qty]'" :id="'prd-qty-'.$i" :label="__('beauty::foh.checkout.qty')" inputmode="decimal" :value="old('products.'.$i.'.qty')" />
                        <x-ui.field :name="'products['.$i.'][rate]'" :id="'prd-rate-'.$i" :label="__('beauty::foh.checkout.rate')" inputmode="decimal" :value="old('products.'.$i.'.rate')" />
                        <x-ui.select :name="'products['.$i.'][professional_id]'" :id="'prd-by-'.$i" :label="__('beauty::foh.checkout.seller')" :options="$professionals"
                                     :selected="old('products.'.$i.'.professional_id')" placeholder="-" />
                        {{-- ⭐ প্যাকেজের পণ্য-সারি থেকে — লাইন শূন্য দামে, প্যাকেজ কাটে বিল নিশ্চিত হলে ([[BeautyCheckout::productPrepaid()]]) --}}
                        @if (($productPrepaid ?? []) !== [])
                            <x-ui.select :name="'products['.$i.'][prepaid]'" :id="'prd-pp-'.$i" :label="__('beauty::prepaid.product_from')" :options="$productPrepaid"
                                         :selected="old('products.'.$i.'.prepaid')" :placeholder="__('beauty::prepaid.pay_at_counter')" data-checkout-product-prepaid />
                        @endif
                    </div>
                @endfor
            </div>
            @error('products') <p role="alert" class="mt-1 text-2xs text-(--color-danger)">{{ $message }}</p> @enderror
        </section>

        <section data-boxed data-checkout-tips class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4">
            <h2 class="mb-2 text-sm font-semibold">{{ __('beauty::foh.checkout.tips') }}</h2>
            {{-- ⭐ টিপ কোন কর্মীর — তালিকা থেকে বাছা (কমিশন আর টিপের খাতা কর্মী ধরে মেলে); তালিকায় না থাকলে নাম লেখা যায়
                 (গভীর অডিট, ২১ ডিসেম্বর ২০২৬) --}}
            <div class="grid gap-3 sm:grid-cols-4">
                @for ($i = 0; $i < 2; $i++)
                    <x-ui.select :name="'tips['.$i.'][professional_id]'" :id="'tip-pro-'.$i" :label="__('beauty::foh.checkout.tip_name')" :options="$professionals"
                                 :selected="old('tips.'.$i.'.professional_id')" placeholder="—" data-tip-professional />
                    <x-ui.field :name="'tips['.$i.'][name]'" :id="'tip-'.$i" :label="__('beauty::foh.checkout.tip_other')" :value="old('tips.'.$i.'.name')" />
                    <x-ui.field :name="'tips['.$i.'][amount]'" :id="'tip-amt-'.$i" :label="__('beauty::foh.checkout.tip_amount')" inputmode="decimal" :value="old('tips.'.$i.'.amount')" />
                    @if ($i === 0)
                        <x-ui.select name="money_account_id" :label="__('beauty::foh.checkout.money_account')" :options="$accounts" :selected="old('money_account_id')" placeholder="-" />
                    @else
                        <div></div>
                    @endif
                @endfor
            </div>
            @error('tips') <p role="alert" class="mt-1 text-2xs text-(--color-danger)">{{ $message }}</p> @enderror
            @error('money_account_id') <p role="alert" class="mt-1 text-2xs text-(--color-danger)">{{ $message }}</p> @enderror
        </section>

        {{-- ⭐ কর্মীর বিল প্রতিষ্ঠানের নামে — বাকি-বিক্রি, ক্যাশিয়ার টাকা নেন না (পরিকল্পনা ৫৭; [[\App\Modules\Beauty\Customers\CorporateAccounts]]) --}}
        @if (($corporate ?? null) !== null)
            <section data-boxed data-checkout-corporate class="rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
                <label class="flex items-center gap-2"><input type="checkbox" name="to_company" value="1" @checked(old('to_company'))> <span>{{ __('beauty::corporate.to_company', ['company' => $corporate['company']]) }}</span></label>
                <p class="mt-1 text-xs text-(--color-ink-muted)">{{ __('beauty::corporate.to_company_hint') }}</p>
                @error('to_company') <p role="alert" class="mt-1 text-2xs text-(--color-danger)">{{ $message }}</p> @enderror
            </section>
        @endif

        {{-- ⭐ হোটেলের স্পা — বিল রুমে: টাকা হোটেলের পাওনায়, নগদ নয়; রুম আর অতিথির নাম PMS-এ মেলে (পরিকল্পনার সারি 95) --}}
        @if (($roomLink ?? null) !== null)
            <section data-boxed data-checkout-room class="grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm sm:grid-cols-3 sm:items-end">
                <label class="flex items-center gap-2 sm:col-span-3"><input type="checkbox" name="room_charge" value="1" @checked(old('room_charge'))> <span>{{ __('beauty::pms.charge_to_room') }}</span></label>
                <x-ui.field name="room_no" :label="__('beauty::pms.room')" maxlength="20" :value="old('room_no')" />
                <x-ui.field name="guest_name" :label="__('beauty::pms.guest')" maxlength="120" :value="old('guest_name')" />
                <p class="text-xs text-(--color-ink-muted) sm:col-span-3">{{ __('beauty::pms.charge_hint') }}</p>
            </section>
        @endif

        <div class="w-60"><x-ui.select name="warehouse_id" :label="__('beauty::foh.checkout.warehouse')" :options="$warehouses" :selected="old('warehouse_id', array_key_first($warehouses))" /></div>
        @error('state') <p role="alert" class="text-2xs text-(--color-danger)">{{ $message }}</p> @enderror
        {{-- ⭐ ঘরের সেভ-বার — বাতিল আজকের পাতায়, প্রধান কাজ "বিল কাউন্টারে পাঠাও" (Tab2-এর ফর্ম-পাহারা, 19 Dec 2026) --}}
        <x-ui.form-actions :cancel="\Illuminate\Support\Facades\Route::has('beauty.today') ? route('beauty.today') : null" :save="__('beauty::foh.checkout.submit')" />
    </form>

    @if ($booking && ($records ?? []) !== [])
        {{-- ⭐ B3 — বিলের আগে প্রতিটা সেবার নোট আর আগে/পরের ছবি (আলাদা ফর্ম; ফর্মের ভেতরে ফর্ম চলে না) --}}
        <section data-boxed data-checkout-visit-records class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
            <h2 class="mb-2 font-semibold">{{ __('beauty::foh.visit.title') }}</h2>
            @foreach ($bookingLines as $l)
                @if (isset($records[$l['id']]))
                    <div class="border-t border-(--color-border) py-2 first:border-t-0">
                        <b>@if ($l['guest'] ?? null){{ $l['guest'] }} · @endif{{ $l['service'] }}</b>
                        @include('beauty::foh._visit-record', ['r' => $records[$l['id']]])
                    </div>
                @endif
            @endforeach
        </section>
    @endif

    @if ($booking && ($bookingLines ?? []) !== [])
        {{-- ⭐ কাজের ভাগ — এক সেবায় একাধিক কর্মী; প্রতিটা লাইনের আলাদা ফর্ম (ফর্মের ভেতরে ফর্ম চলে না) --}}
        <section data-boxed data-checkout-shares class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
            <h2 class="mb-1 font-semibold">{{ __('beauty::foh.shares.title') }}</h2>
            <p class="mb-3 text-xs text-(--color-ink-muted)">{{ __('beauty::foh.shares.hint') }}</p>
            @foreach ($bookingLines as $l)
                <form method="POST" action="{{ route('beauty.checkout.booking.shares', [$booking->public_id, $l['public_id']]) }}" class="border-t border-(--color-border) py-3 first:border-t-0" data-share-line="{{ $l['public_id'] }}">
                    @csrf
                    <p class="mb-2 font-medium">@if ($l['guest'] ?? null){{ $l['guest'] }} · @endif{{ $l['service'] }}</p>
                    <div class="grid gap-3 sm:grid-cols-[1fr_8rem_1fr_8rem_1fr_8rem]">
                        @for ($i = 0; $i < 3; $i++)
                            <x-ui.select :name="'share['.$i.'][professional_id]'" :id="'share-'.$l['id'].'-'.$i" :label="__('beauty::foh.shares.pro')" :options="$pros"
                                         :selected="$l['shares'][$i]['professional_id'] ?? null" placeholder="-" />
                            <x-ui.field :name="'share['.$i.'][percent]'" :id="'share-pct-'.$l['id'].'-'.$i" :label="__('beauty::foh.shares.percent')" inputmode="decimal"
                                        :value="$l['shares'][$i]['share_percent'] ?? ''" />
                        @endfor
                    </div>
                    @error('share_'.$l['public_id']) <p role="alert" class="mt-1 text-2xs text-(--color-danger)">{{ $message }}</p> @enderror
                    <div class="mt-2"><x-ui.button type="submit" data-share-save>{{ __('beauty::foh.shares.save') }}</x-ui.button></div>
                </form>
            @endforeach
        </section>
    @endif

    @if ($booking)
        {{-- ⓘ বিল কাউন্টারে না নিয়ে গ্রাহক ফোনে দিতে চাইলে — আলাদা ফর্ম (ফর্মের ভেতরে ফর্ম চলে না) --}}
        <section data-boxed data-checkout-pay-link class="mt-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-4 text-sm">
            <h2 class="mb-2 font-semibold">{{ __('beauty::foh.pay_link.title') }}</h2>
            @error('amount') <p role="alert" class="mb-2 text-(--color-danger)" data-pay-link-error>{{ $message }}</p> @enderror
            @if (session('beauty_pay_link'))
                <p class="mb-2 text-(--color-success)" role="status" data-pay-link-sent>{{ session('status') }} <span class="break-all text-(--color-ink-muted)">{{ session('beauty_pay_link') }}</span></p>
            @endif
            @include('beauty::foh._pay-link', ['appointment' => $booking, 'purpose' => 'balance'])
            @if ($booking->customer_id === null) <p class="text-(--color-ink-muted)">{{ __('beauty::pay.refuse.no_phone') }}</p> @endif
        </section>
    @endif
</x-layouts.app>
