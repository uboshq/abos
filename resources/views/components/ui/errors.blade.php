{{--
    কেন কাজটা হলো না — এক জায়গায়, এক চেহারায়।

    ── ⛔ কী ভাঙা ছিল, ৭ সেপ্টেম্বর ২০২৬ ────────────────────────────────
    লাইভে একটা বিক্রয় ফেরত নিশ্চিত করতে গিয়ে **কিছুই ঘটেনি** — বোতামটা
    চাপা গেল, পাতা ফিরে এল, কাগজ খসড়াই রইল, আর পর্দা **একটা শব্দও বলল
    না**।

    ⓘ সার্ভার ঠিকই আটকাচ্ছিল, আর কারণটাও সুন্দর বাংলায় লেখা ছিল:

        "গুঁড়ো দুধ ১ কেজি যতটা বেরিয়েছিল তার বেশি ফেরত নেওয়া যায় না।"

    ⚠️ কিন্তু ওই show-পর্দায় `$errors` দেখানোর কোনো ব্যবস্থাই ছিল না।
    ⛔ ৩৬টা show-পর্দার মধ্যে **২৩টাতেই ছিল না** — অর্থাৎ নিয়মটা জানা
    ছিল (১৩টায় হাতে লেখা ছিল), শুধু বাকিগুলোয় পৌঁছায়নি।

    ── কেন নীরব ব্যর্থতা সবচেয়ে খারাপ ──────────────────────────────────
    ⓘ ব্যবহারকারী তিনবার বোতাম চাপেন, তারপর ধরে নেন ব্যবস্থাটা ভাঙা।
    ⚠️ **অথচ ব্যবস্থাটা ঠিক কাজ করছিল** — সে একটা ভুল আটকাচ্ছিল, শুধু
    বলতে পারছিল না। ⭐ যে অস্বীকার কারণ বলে না, সে অস্বীকারও নয়; সে
    কেবল একটা বোতাম যা কাজ করে না।

    ── কেন কম্পোনেন্ট, প্রতিটা পর্দায় হাতে লেখা নয় ─────────────────────
    ⭐ হাতে লেখা ছিল বলেই ২৩ জায়গায় বাদ পড়েছে। ⓘ এক জায়গায় থাকলে
    চেহারাটাও এক থাকে, আর নতুন পর্দায় এক লাইনেই আসে।

    ── ⭐ প্রতি অনুরোধে একবারই — layout-ও বসায় (fe, ২৪ অক্টোবর ২০২৬) ────
    ⛔ ১৪টা কাগজের পাতায় (বিলের তালিকা, চালানের ভাড়া …) এই বাক্স ছিলই না;
    ঘরহীন কারণ (`posting`, `account`, `status`) চুপচাপ হারাত। তাই
    [[layouts.app]] পাতার উপরে এটা বসায়, দুই নিয়মে:
    ① পাতার নিজের বাক্স (এই কম্পোনেন্ট) আগে আঁকা হলে সে-ই দেখায় — চিহ্ন
       অনুরোধে (`ui.errors.drawn`); পরের কোনো বাক্স কিছু দেখায় না।
    ② layout পাতার আঁকা লেখা দেয় (`shown`) — পাতার slot layout-এর আগে আঁকা
       হয়, তাই জানা যায় কোন কারণ পাতা নিজে (হাতে লেখা তালিকায় বা ঘরের নিচে)
       দেখিয়েছে। layout কেবল বাকিগুলো দেখায় — কোনো কারণ দুবার নয়, হারায়ও না।
    ⛔ "দেখানো" মানে পুরো লেখাটা নিজের ঘরে — দুই ট্যাগের মাঝে একা (`<li>…</li>`,
       ঘরের নিচের `<p>…</p>`), পাতা যেভাবে আঁকে সেভাবে escape করে (e()), ফাঁকা
       জায়গা এক করে। বড় কোনো লেখার অংশ হিসেবে থাকলে সেটা দেখানো নয় — নইলে
       ছোট একটা কারণ ("খাত নেই") অন্য বাক্যের ভিতরে মিলে হারিয়ে যেত (fe)।
--}}
@props(['shown' => null])
@php
    $errorsAlreadyShown = (bool) request()->attributes->get('ui.errors.drawn', false);
    $pageText = $shown === null ? null : (string) preg_replace('/\s+/u', ' ', (string) $shown);
    /*
     * ⛔ `$errors` কেবল ওয়েবের অনুরোধে ভাগ হয় (ShareErrorsFromSession) — পাতা সরাসরি আঁকলে (`view(...)->render()`, দাবি, ছাপা, মেইল)
     * নেই; layout এখন এই বাক্স সবখানে বসায়, তাই না থাকলে খালি থলে, ভাঙা পাতা নয় (Mac, Finance, ২৫ অক্টোবর ২০২৬:
     * TheWarningSignsWereScatteredAcrossSixScreensTest)।
     */
    $errorsToShow = $errorsAlreadyShown ? [] : array_values(array_filter(($errors ?? new \Illuminate\Support\ViewErrorBag)->all(),
        fn ($message) => $pageText === null || ! preg_match(
            '/>\s?'.preg_quote(trim((string) preg_replace('/\s+/u', ' ', e($message))), '/').'\s?</u', $pageText)));
@endphp
{{-- ⭐ সারির ভুল সারির পাশেও — অনুরোধে একবার ([[RowErrors]], `row-errors.js`; অডিট B-11, ৩০ ডিসেম্বর ২০২৬) --}}
@if (isset($errors) && $errors->any() && ! request()->attributes->get('ui.errors.rows', false))
    @php
        request()->attributes->set('ui.errors.rows', true);
        $rowErrors = \App\Core\Support\RowErrors::of($errors->getBag('default'), request()->hasSession() ? (array) old() : []);
    @endphp
    @if ($rowErrors !== [])
        <div hidden data-row-errors="{{ json_encode($rowErrors, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) }}"></div>
    @endif
@endif
@if ($errorsToShow !== [])
    @php(request()->attributes->set('ui.errors.drawn', true))
    <div role="alert"
         class="mb-4 rounded-(--radius-field) bg-(--color-badge-danger-bg) px-3 py-2 text-sm
                text-(--color-badge-danger-ink)">
        {{-- ⓘ একটা কারণ হলে বুলেট নয় — একটা তালিকা যার একটাই সারি, সেটা তালিকা নয় --}}
        @if (count($errorsToShow) === 1)
            {{ $errorsToShow[0] }}
        @else
            <ul class="list-inside list-disc">
                @foreach ($errorsToShow as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif
    </div>
@endif
