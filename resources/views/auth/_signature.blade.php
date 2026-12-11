{{--
    ⭐ লগইন পাতার পাদটীকা — "Powered by UNIVER", "Developed by", সংস্করণ আর তারিখ ([[auth.signin]])।
    ⓘ একই লেখা দুই জায়গায় বসে: কার্ডের ভিতরে (সবসময়, ABOS-এ হুবহু আগের মতো) আর আদি কর্পোরেশনের লাইভে চওড়া পর্দায়
    দুই কোণের বাক্সে (`split` = true: ক্রেডিট ডানে, সংস্করণ বাঁয়ে; মালিক, ১১ ডিসেম্বর ২০২৬)।
--}}
@if ($split ?? false)<div class="sig-corner-box sig-corner-box--credit" data-sig-credit>@endif
                {{--
                    UNIVER-এর লকআপ — চিহ্ন বাঁয়ে, নাম আর স্লোগান ডানে।

                    ── কেন গঠনটা বদলাল ──────────────────────────────
                    আগে তিনটা জিনিস এক সারিতে ছিল আর স্লোগানটা পুরো
                    সারির নিচে মাঝখানে — অর্থাৎ স্লোগানটা "Powered by"
                    কথাটারও নিচে পড়ত, যেন ওটা ABOS-এর স্লোগান।
                    **কিন্তু "Empowering Tomorrow" UNIVER-এর কথা**, তাই
                    ওটা UNIVER-এর নামের নিচেই বসতে হবে, আর নামের বাঁ
                    কিনারায় মিলে — মালিকের পাঠানো ছবিটা ঠিক তাই।

                    `items-center` চিহ্নটাকে দুই লাইনের ব্লকের মাঝ
                    বরাবর রাখে; `text-start` ব্লকটাকে বাঁয়ে মেলায়,
                    বাইরের `text-center` থাকা সত্ত্বেও।
                --}}
                <div class="flex items-center justify-center gap-1.5 whitespace-nowrap">
                    <span>{{ __('core.brand.powered_by') }}</span>

                    {{-- aria-hidden — নামটা পাশেই লেখা, পর্দা-পাঠক
                         যেন একই কথা দুবার না বলে --}}
                    <img src="{{ asset('brand/univer-mark.png') }}" alt="" aria-hidden="true"
                         class="size-9 shrink-0 object-contain">

                    {{-- ⭐ "Empowering Tomorrow" সোনালি, নামের ঠিক সমান চওড়া — ফাঁক অক্ষরের মাঝে ([[fitSignature]]; মালিক, ২ ডিসেম্বর ২০২৬) --}}
                    <span class="sig-name text-start leading-tight" data-sig-name>
                        <b class="sig-univer-name font-semibold tracking-wide" style="font-size: 15px;">{{-- ⓘ UNIVER-চিহ্নের নীল, সাদায় পড়ার মতো গাঢ় (মালিক, ৩১ অক্টোবর ২০২৬) --}}{{ __('core.brand.powered_by_name') }}</b>
                        <em class="font-semibold text-(--color-brand-gold-deep)" style="font-size: 12.5px;">{{ __('core.brand.powered_by_slogan') }}</em>
                    </span>
                </div>

                <p class="mt-2">{{ __('core.brand.developed_by') }}</p>
@if ($split ?? false)</div><div class="sig-corner-box sig-corner-box--release" data-sig-release>@endif
                {{-- ⭐ সফটওয়্যার নিজের নামে সই করে — রঙিন ABOS লোগো + "Version x", তারিখের লাইনের সমান চওড়া; লোগো বাড়ে (মালিক, ২ ডিসেম্বর ২০২৬) --}}
                <p class="mt-1.5 tabular-nums text-sm font-semibold text-(--color-ink)" data-release-line>
                    <span class="sig-ver" data-sig-ver>
                        <img src="{{ asset('brand/abos-logo-lockup-transparent.png') }}" alt="ABOS" width="748" height="239" style="width: 70px">
                        <span>Version {{ \App\Core\Support\Release::padded() }}</span>
                    </span>
                </p>
                <p class="tabular-nums" data-release-dates>
                    @if (\App\Core\Support\Release::shownDate() !== '')
                        {{ __('core.brand.released') }} {{ \App\Core\Support\Release::shownDate() }}
                    @endif
                    @if (\App\Core\Support\Release::updatedDate())
                        · {{ __('core.brand.updated') }} {{ \App\Core\Support\Release::updatedDate() }}
                    @endif
                </p>
@if ($split ?? false)</div>@endif
