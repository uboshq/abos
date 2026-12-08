{{--
    ⭐ বের হওয়ার ৬০ সেকেন্ড আগের সতর্কতা (মালিক, ৮ ডিসেম্বর ২০২৬; NIST SP 800-63B §7.2, OWASP ASVS V3; [[idle-watch.js]])।

    ⓘ খোলে, গোনে আর বন্ধ করে [[idle-watch.js]] — এখানে কেবল খোলস। `role="alertdialog"`, শিরোনাম আর বাক্য দিয়ে নাম আর বিবরণ;
      চোখের গোনা `data-idle-lead`-এ প্রতি সেকেন্ডে (aria-live নয়, নইলে পর্দা-পাঠক প্রতি সেকেন্ডে কথা বলত), আর পর্দা-পাঠকের
      জন্য আলাদা `aria-live` ঘর, কেবল ৬০/৩০/১৫/১০/৫-এ।
    ⓘ প্রথম ফোকাস "থাকছি"-তে (`autofocus`) — Enter চাপলেই থাকা; Esc-ও থাকা (জানালা বন্ধ = সামনে আছেন)।
    ⛔ "এখনই বেরোই" = সাধারণ বের হওয়ার ফর্ম (POST, CSRF) — জানালার ভিতরে, তাই কোনো পাতার ফর্মের ভিতরে পড়ে না।
--}}
<dialog id="abos-idle-warn" role="alertdialog" aria-modal="true"
        aria-labelledby="abos-idle-warn-title" aria-describedby="abos-idle-warn-lead"
        class="m-auto w-full max-w-sm rounded-(--radius-card) border border-(--color-border) bg-(--color-surface-card) p-0 text-(--color-ink)">
    <div class="grid gap-3 p-5">
        <h2 id="abos-idle-warn-title" class="text-base font-semibold">{{ __('auth.idle.warn_title') }}</h2>
        <p id="abos-idle-warn-lead" data-idle-lead class="text-sm tabular-nums"
           data-template="{{ __('auth.idle.warn_lead') }}">{{ __('auth.idle.warn_lead', ['seconds' => 60]) }}</p>
        <p data-idle-spoken class="sr-only" aria-live="assertive" aria-atomic="true"></p>

        <form method="POST" action="{{ route('logout') }}" data-idle-leave class="grid gap-2 sm:grid-cols-2">
            @csrf
            <button type="button" data-idle-stay autofocus
                    class="inline-flex min-h-(--spacing-touch) touch-manipulation items-center justify-center rounded-(--radius-field) bg-(--color-brand-500) px-4 text-sm font-medium text-(--color-brand-ink) transition-colors hover:bg-(--color-brand-600)">
                {{ __('auth.idle.warn_stay') }}
            </button>
            <button type="button" data-idle-leave-button
                    class="inline-flex min-h-(--spacing-touch) touch-manipulation items-center justify-center rounded-(--radius-field) border border-(--color-border) bg-(--color-surface-card) px-4 text-sm font-medium text-(--color-ink) transition-colors hover:bg-(--color-surface-app)">
                {{ __('auth.idle.warn_leave') }}
            </button>
        </form>
    </div>
</dialog>
