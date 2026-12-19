{{-- ⓘ কোম্পানির লোগো (চাপলে হোম) — [[shell.topbar]] থেকে আলাদা করা, কারণ UBOS রূপে এটা রেলের কলামে বসে (মালিক, ১৮ ডিসেম্বর ২০২৬) --}}
<a href="{{ route('dashboard') }}" data-shell-logo data-shell-brand="{{ $company?->id }}"
   class="flex shrink-0 items-center rounded-(--radius-field)
          focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-(--color-brand-500)"
   title="{{ $brandName }}"
   @unless ($brandLogo) aria-label="{{ $brandName }}" @endunless>
    @php
        // ⭐ স্বচ্ছ লোগো (PNG/SVG/WebP) পাত ছাড়া — বারের রং ভেতর দিয়ে দেখা যায়, লোগো নিজের মাপে পুরো দেখায়, কাটা পড়ে না
        //   (মালিক, ২০ ডিসেম্বর ২০২৬: আদির লোগো "ট্রান্সপারেন্ট … ব্যাকগ্রাউন্ডের কালার যাতে ভিতর দিয়ে আসে")
        $clearLogo = $brandLogo && preg_match('/\.(png|svg|webp)(\?|$)/i', (string) $brandLogo) === 1;
    @endphp
    @if ($brandLogo && $clearLogo)
        <span data-logo-clear class="flex h-10 items-center justify-center">
            <img src="{{ $brandLogo }}" alt="{{ $brandName }}" data-company-logo class="h-full w-auto max-w-56 object-contain">
        </span>
    @elseif ($brandLogo)
        <span @class(["flex size-10 items-center justify-center overflow-hidden", "rounded-[10px]" => ! ($square ?? false)]) style="background: var(--color-company-logo-plate)">
            {{-- ⭐ লোগো পুরো বাক্স জুড়ে, ফাঁক ছাড়া (মালিক, ১৬ ডিসেম্বর ২০২৬: "ফুল বক্সটার মধ্যে বসবে"); যেকোনো মাপের লোগো বাক্স ভরে (cover) — পাশে সাদা ফাঁক থাকে না --}}
            <img src="{{ $brandLogo }}" alt="{{ $brandName }}" data-company-logo
                 style="width: 100%; height: 100%; object-fit: cover;">
        </span>
    @else
        <span data-company-initials aria-hidden="true"
              @class(["grid size-10 shrink-0 place-items-center text-[13px] font-bold leading-none", "rounded-[10px]" => ! ($square ?? false)])
              style="background: var(--color-company-mark-{{ $brandTone }}); color: var(--color-company-mark-ink)">{{ $brandInitials }}</span>
    @endif
</a>
