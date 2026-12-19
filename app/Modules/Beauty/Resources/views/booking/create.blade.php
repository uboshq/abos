{{--
    ⭐ রিসেপশন থেকে নতুন বুকিং (CO 19 Dec) — ধাপ 1: গ্রাহক খোঁজা বা নতুন (নাম আর মোবাইল); ধাপ 2: "+ সারি"-তে যত খুশি সেবা,
       প্রতিটায় কর্মী (যিনি খালি বা নির্দিষ্ট), পরপর; নিচে মোট সময় আর দাম; তারপর পুরো সারির একসাথে খালি সময় বেছে বুক।
    ⓘ খালি সময় বুকিং ইঞ্জিনের (সারিগুলো পরপর বসায়); এখানে কোনো হিসাব নেই। JS ছাড়াই চলে: সারি যোগ/বাদ GET ফর্মেরই বোতাম।
--}}
<x-layouts.app :menu="$menu">
    <x-slot:title>{{ __('beauty::menu.new_booking') }}</x-slot:title>

    <x-ui.page-header :title="__('beauty::menu.new_booking')" />
    <x-ui.errors />

    <form method="GET" class="mb-4 grid gap-4 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-3" data-boxed data-booking-find>
        {{-- ধাপ 1 — গ্রাহক --}}
        <fieldset class="grid gap-3" data-booking-guest>
            <legend class="mb-2 text-sm font-semibold">{{ __('beauty::desk.guest.step') }}</legend>
            @if ($guest !== null)
                <input type="hidden" name="customer_id" value="{{ $guest->id }}">
                <div class="flex flex-wrap items-center gap-3 text-sm" data-booking-guest-picked>
                    <span>{{ __('beauty::desk.guest.picked') }}: <b>{{ $guest->nameWithPoint() }}</b> · {{ $guest->phone }}</span>
                    {{-- ⓘ লিংক, বোতাম নয় — Enter চাপলে ফর্মের প্রথম বোতামটাই চলে, তাতে গ্রাহক মুছে যেত --}}
                    <x-ui.button :href="request()->fullUrlWithoutQuery(['customer_id', 'add_row', 'drop_row'])" tone="secondary">{{ __('beauty::desk.guest.change') }}</x-ui.button>
                </div>
            @else
                <div class="grid gap-3 sm:grid-cols-4 sm:items-end">
                    <div class="sm:col-span-3">
                        <x-ui.field name="guest_q" :label="__('beauty::desk.guest.search')" :value="$guestQ" />
                    </div>
                    <x-ui.button type="submit" tone="secondary">{{ __('beauty::desk.guest.look') }}</x-ui.button>
                </div>
                @if ($guestQ !== '')
                    @if ($found->isEmpty())
                        <p class="text-sm text-(--color-ink-muted)">{{ __('beauty::desk.guest.none') }}</p>
                    @else
                        <div class="flex flex-wrap gap-2" role="group" aria-label="{{ __('beauty::desk.guest.found') }}">
                            @foreach ($found as $c)
                                <label class="flex cursor-pointer items-center gap-1 rounded-(--radius-field) border border-(--color-border) px-2 py-1 text-sm" data-guest-hit>
                                    <input type="radio" name="customer_id" value="{{ $c->id }}">
                                    <span><b>{{ $c->nameWithPoint() }}</b> · {{ $c->phone }}</span>
                                </label>
                            @endforeach
                        </div>
                    @endif
                @endif
                <p class="text-sm font-semibold">{{ __('beauty::desk.guest.new') }}</p>
                <div class="grid gap-3 sm:grid-cols-2">
                    <x-ui.field name="name" id="find-name" :label="__('beauty::desk.name')" :value="$newName" />
                    <x-ui.field name="phone" id="find-phone" :label="__('beauty::desk.phone')" type="tel" :value="$newPhone" />
                </div>
            @endif
        </fieldset>

        {{-- ধাপ 2 — সেবার সারি, যত খুশি --}}
        <fieldset class="grid gap-3" data-booking-rows>
            <legend class="mb-2 text-sm font-semibold">{{ __('beauty::desk.rows.step') }}</legend>
            @foreach ($lines as $i => $l)
                <div class="grid gap-3 sm:grid-cols-7 sm:items-end" data-booking-row="{{ $i }}">
                    <div class="sm:col-span-3">
                        <x-ui.select name="lines[{{ $i }}][service_id]" id="line-{{ $i }}-service" :label="__('beauty::desk.service').' '.($i + 1)" :options="$services" :selected="$l['service_id']" placeholder="-" />
                    </div>
                    <div class="sm:col-span-3">
                        <x-ui.select name="lines[{{ $i }}][professional_id]" id="line-{{ $i }}-pro" :label="__('beauty::desk.professional')" :options="$pros" :selected="$l['professional_id']" :placeholder="__('beauty::desk.any_pro')" />
                    </div>
                    @if (count($lines) > 1)
                        <x-ui.button type="submit" name="drop_row" value="{{ $i }}" tone="secondary" :aria-label="__('beauty::desk.rows.drop').' '.($i + 1)">{{ __('beauty::desk.rows.drop') }}</x-ui.button>
                    @endif
                </div>
            @endforeach
            <div>
                <x-ui.button type="submit" name="add_row" value="1" tone="secondary" data-booking-add-row>{{ __('beauty::desk.rows.add') }}</x-ui.button>
            </div>
        </fieldset>

        {{-- মোট সময় আর দাম --}}
        <dl class="grid gap-2 text-sm sm:grid-cols-2" data-booking-totals>
            <div class="flex gap-2"><dt>{{ __('beauty::desk.rows.total_time') }}:</dt><dd class="font-semibold tabular-nums" data-total-min="{{ $totalMin }}">{{ $totalMin }} {{ __('beauty::desk.min') }}</dd></div>
            <div class="flex gap-2"><dt>{{ __('beauty::desk.rows.total_price') }}:</dt><dd class="font-semibold tabular-nums" data-total-price="{{ $totalPrice }}">{{ \App\Core\Support\Money::format($totalPrice, 2) }}</dd></div>
            <p class="text-xs text-(--color-ink-muted) sm:col-span-2">{{ __('beauty::desk.rows.price_hint') }}</p>
        </dl>

        <div class="grid gap-3 sm:grid-cols-4 sm:items-end">
            <div>
                <label class="mb-1 block text-sm" for="booking-date">{{ __('beauty::desk.date') }}</label>
                <x-ui.date name="date" id="booking-date" :value="$date" />
            </div>
            <x-ui.button type="submit" tone="secondary">{{ __('beauty::desk.find') }}</x-ui.button>
        </div>
    </form>

    @if ($chosen !== [] && ! request()->boolean('add_row') && ! request()->filled('drop_row'))
        @if ($starts === [])
            <x-ui.empty-state :message="__('beauty::desk.none_free')" />
        @else
            <form method="POST" action="{{ route('beauty.booking.store') }}" class="grid gap-3 rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-3" data-boxed data-booking-make>
                @csrf
                @foreach ($chosen as $i => $l)
                    <input type="hidden" name="lines[{{ $i }}][service_id]" value="{{ $l['service_id'] }}">
                    <input type="hidden" name="lines[{{ $i }}][professional_id]" value="{{ $l['professional_id'] }}">
                @endforeach
                <input type="hidden" name="form_key" value="{{ $formKey }}">

                <fieldset>
                    <legend class="mb-2 text-sm font-semibold">{{ count($chosen) > 1 ? __('beauty::desk.rows.together') : __('beauty::desk.pick_time') }}</legend>
                    <p class="mb-2 text-xs text-(--color-ink-muted)">{{ __('beauty::desk.snug_hint') }}</p>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($starts as $n => $s)
                            <label class="flex cursor-pointer items-center gap-1 rounded-(--radius-field) border border-(--color-border) px-2 py-1 text-sm" data-free-start="{{ $s['label'] }}">
                                <input type="radio" name="starts_at" value="{{ $s['value'] }}" @checked($n === 0) required>
                                <span><b>{{ $s['label'] }}</b>–{{ $s['ends'] }}@if ($s['pro'] !== '') · {{ $s['pro'] }}@endif @if ($s['snug'])<span class="text-(--color-success)" data-snug>★ {{ __('beauty::desk.snug') }}</span>@endif</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <div class="grid gap-3 sm:grid-cols-3">
                    @if ($guest !== null)
                        <input type="hidden" name="customer_id" value="{{ $guest->id }}">
                    @else
                        <x-ui.field name="phone" :label="__('beauty::desk.phone')" type="tel" :value="$newPhone" />
                        <x-ui.field name="name" :label="__('beauty::desk.name')" :value="$newName" />
                        {{-- ⭐ কে নিয়ে এলেন (পরিকল্পনার সারি ৪৫) — নতুন অতিথির, প্রথম বিলের আগে --}}
                        <x-ui.field name="referrer_phone" :label="__('beauty::guest.referral.phone')" type="tel" />
                    @endif
                    <x-ui.field name="notes" :label="__('beauty::desk.notes')" />
                </div>

                {{-- ⭐ নিয়মিত বুকিং — খালি রাখলে একবারই --}}
                <div class="grid gap-3 sm:grid-cols-3" data-booking-repeat>
                    <x-ui.select name="repeat_weeks" :label="__('beauty::desk.repeat.every')" :options="$repeatWeeks" placeholder="-" />
                    <x-ui.field name="repeat_times" :label="__('beauty::desk.repeat.times')" type="number" inputmode="numeric" min="2" max="12" />
                </div>

                <x-ui.form-actions :cancel="route('beauty.calendar')" :save="__('beauty::desk.book')" />
            </form>
        @endif
    @endif
</x-layouts.app>
