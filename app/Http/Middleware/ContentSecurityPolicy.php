<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Support\Csp;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * পাতা কোথা থেকে জিনিস আনতে পারবে — ব্রাউজারকে বলে দেওয়া।
 *
 * ── কী ছিল না, ৩১ আগস্ট ২০২৬ ─────────────────────────────────────────
 * লাইভ সার্ভারে HSTS, X-Frame-Options, X-Content-Type-Options আর
 * Referrer-Policy চারটাই বসানো ছিল — **কেবল CSP ছিল না**। ওটাই একমাত্র
 * হেডার যেটা বলে "এই পাতা বাইরের কোনো সার্ভার থেকে স্ক্রিপ্ট আনবে না,
 * আর কোনো তথ্য বাইরে পাঠাবে না"।
 *
 * ক্রেতার IT বিভাগ নিরাপত্তার তালিকা মেলাতে গিয়ে প্রথমেই এটা খোঁজে।
 *
 * ── ⭐ `unsafe-inline` চলে গেছে — ১৪ সেপ্টেম্বর ২০২৬ ──────────────────
 * আগে এখানে লেখা ছিল *"ওগুলো সরানো একটা সত্যিকারের কাজ"*, আর সেটা
 * সত্যি ছিল — কিন্তু **কাজটা কত বড় তা কেউ মেপে দেখেনি**। মেপে পাওয়া গেল:
 *
 *     সত্যিকারের ইনলাইন `<script>`  ৯টা ফাইলে
 *     সত্যিকারের ইনলাইন `<style>`   ৩টা ফাইলে
 *     তৃতীয় পক্ষের JS লাইব্রেরি      ০ (কেবল Alpine)
 *
 * বারোটা জায়গায় `@nonce` বসানোই যথেষ্ট ছিল। ⓘ অর্থাৎ এক বছর ধরে
 * সুরক্ষাটা বন্ধ ছিল একটা **অনুমানের** কারণে, বাধার কারণে নয়।
 *
 * ⭐ এখন কেউ একটা ঘরে `<script>` লিখে জমা দিলে, আর সেটা কোথাও এস্কেপ
 * না হয়ে ছাপা হলে, ব্রাউজার সেটা **চালাবে না** — চিহ্নটা নেই।
 * চিহ্ন কীভাবে তৈরি ও ঘোরে: [[App\Core\Support\Csp]].
 *
 * ── ⭐ `unsafe-eval`-ও চলে গেছে — ১৯ সেপ্টেম্বর ২০২৬ ────────────────────
 * নিরীক্ষার ধাপ ৩.১। Alpine-এর সাধারণ সংস্করণ অ্যাট্রিবিউটের লেখাটা
 * `new Function()` দিয়ে চালাত, তাই `eval` ছাড়া চলত না। ⓘ এখন অ্যাপ চলে
 * `@alpinejs/csp`-এ, যার নিজের পার্সার আছে — কোনো কোড তৈরি করে চালায় না।
 *
 * ⛔ ঋণটা একবার ভুল মাপা হয়েছিল (১,৯০২ — "CSP সংস্করণ কেবল নাম বোঝে"
 * ধরে নিয়ে)। আসল পার্সার দিয়ে মাপলে ২২৩টা, আর সেগুলো শোধ হয়েছে: বড়
 * যুক্তিগুলো `resources/js/components/`-এ নামওয়ালা কম্পোনেন্ট, ছোটগুলো
 * সরল এক্সপ্রেশন। ⚠️ পাঁচটা ইনলাইন `<script>` বৈশ্বিক ফাংশন লিখত আর
 * পর্দা সেগুলো ডাকত — CSP-Alpine বৈশ্বিক নাম দেখে না, তাই ওগুলোও মডিউলে।
 *
 * ⭐ দুইটা পাহারা:
 *   · `resources/js/csp-expressions.test.js` — প্রতিটা ব্লেডের প্রতিটা
 *     এক্সপ্রেশন CSP-Alpine-এর **নিজের** পার্সার দিয়ে পড়ে (`npm test`)
 *   · [[TheBrowserNeverEvaluatesOurCodeTest]] — নীতিতে `unsafe-eval` নেই,
 *     আর পাঠানো বান্ডলে `Function(` নেই
 *
 * ⓘ বাইরে থেকে ঢোকানো `<script>` আগেই আটকাত (nonce); এখন পাতায় থাকা
 * কোডও কোনো লেখাকে কোড বানিয়ে চালাতে পারে না।
 *
 * ── তবু এটা ফাঁকা নয় ─────────────────────────────────────────────────
 * যা আজই আটকায়:
 *   · বাইরের কোনো ডোমেইন থেকে স্ক্রিপ্ট বা স্টাইল আনা;
 *   · `connect-src 'self'` — চুরি করা তথ্য অন্য সার্ভারে পাঠানো;
 *   · `form-action 'self'` — ফর্মকে বাইরের ঠিকানায় submit করানো;
 *   · `base-uri 'self'` — `<base>` বসিয়ে সব লিংক ঘুরিয়ে দেওয়া;
 *   · `frame-ancestors 'self'` — অন্য সাইটে iframe-এ বসিয়ে ক্লিক চুরি।
 *
 * অ্যাপের প্রতিটা অ্যাসেট নিজের ডোমেইনেই আছে (যাচাই করা: ব্লেডে বাইরের
 * ঠিকানা মাত্র একটা, আর সেটা একটা WhatsApp **লিংক**, কোনো ফাইল নয়),
 * তাই এতে কিছু ভাঙার কথা নয়।
 *
 * ── বন্ধ করার সুইচ ───────────────────────────────────────────────────
 * `ABOS_CSP=off` দিলে হেডারটা বসে না। কোনো পর্দা ভাঙলে ডিপ্লয় ফিরিয়ে
 * আনার আগে একটা লাইনেই থামানো যায় — নিরাপত্তার হেডারের জন্য কাউন্টার
 * বন্ধ থাকা সবচেয়ে খারাপ ফল।
 */
class ContentSecurityPolicy
{
    /**
     * @return list<string>
     */
    private function policy(string $nonce): array
    {
        return [
            "default-src 'self'",

            /*
             * ⚠️ nonce থাকলে ব্রাউজার `'unsafe-inline'` **উপেক্ষা করে** —
             * CSP2 থেকে এটাই নিয়ম। তাই "পুরনো ব্রাউজারের জন্য রেখে দিই"
             * বলে ওটা রাখা অর্থহীন হত: যে ব্রাউজার nonce বোঝে সে ওটা
             * মানে না, আর যে বোঝে না তার কাছে গোটা হেডারটাই নতুন।
             *
             * ⓘ `unsafe-eval` নেই — কেন আর কবে থেকে, উপরের মন্তব্যে।
             */
            "script-src 'self' 'nonce-{$nonce}'",

            // Tailwind ফাইল থেকেই আসে; তিনটা ইনলাইন `<style>` চিহ্ন নিয়ে
            "style-src 'self' 'nonce-{$nonce}'",

            /*
             * ⓘ ১২০টা ইনলাইন `style=` অ্যাট্রিবিউট, আর Alpine-এর
             * `x-show` নিজেও `element.style.display` বসায়। আলাদা করে না
             * বললে উপরের `style-src` অ্যাট্রিবিউটেও খাটত, আর প্রতিটা
             * `x-show` নীরবে কাজ করা বন্ধ করত।
             *
             * ⭐ ভাগ করার লাভটা আসল: ইনজেক্ট করা গোটা `<style>` ব্লক
             * এখন আটকায়, অথচ অ্যাট্রিবিউট চলে।
             */
            "style-src-attr 'unsafe-inline'",

            /*
             * data: — বারকোড ও কিউআর ছবি ইনলাইন হিসেবে তৈরি হয়।
             * ⭐ blob: — স্ক্যানের পাতার ছোট ছবি, ব্যবহারকারীর নিজের বাছা ফাইল থেকে ব্রাউজারেই (`URL.createObjectURL`,
             * [[documentScan.addPages]]; ১১ অক্টোবর ২০২৬, documents রিভিউ ⛔৭)। ⓘ `'self'` blob: ঢাকে না, তাই লাইভে ছবিগুলো আসত না।
             * ⓘ blob: কেবল ছবিতে — লিপি (`script-src`) আর সংযোগে (`connect-src`) নয়; একটা blob ছবি কোড চালায় না।
             */
            "img-src 'self' data: blob:",
            "font-src 'self' data:",

            /*
             * ⭐ The office LiveKit (messenger calls, owner "ok" 21 Nov 2026) — only its own origin, only when it is set
             * ([[LiveKitToken]]). ⓘ The signalling socket is the one connection CSP governs; the voice/picture (WebRTC)
             * is not a fetch and needs no entry.
             */
            trim("connect-src 'self' ".$this->callServer()),
            /*
             * ⓘ Voice messages: the recording is heard back from a blob: before it is sent; received ones come from 'self'.
             */
            "media-src 'self' blob:",
            /*
             * ⭐ WhatsApp-এর দুইটা ঠিকানা — কেবল এই দুইটা (১০ নভেম্বর ২০২৬, পার্টির WhatsApp-এ)।
             * ⓘ "হোয়াটসঅ্যাপে পাঠান" ফর্মটা আমাদের সার্ভারে যায়, খাতায় লেখে, তারপর wa.me-তে ফেরত পাঠায়
             * ([[PaperShareController::whatsapp()]]); wa.me নিজে আবার api.whatsapp.com-এ পাঠায়।
             * ⚠️ Chrome `form-action` ফেরত-পাঠানোর ওপরেও খাটায়: `'self'` একা থাকলে খাতায় সারি পড়ত, অথচ WhatsApp খুলত না।
             * ⭐ ডিজিটাল কমার্স D3 (১৯ ডিসেম্বর ২০২৬) — পেমেন্ট গেটওয়ের পাতা, একই কারণে: "অনলাইনে দিন" ফর্ম আমাদের সার্ভারে যায়
             *   (চেষ্টার সারি), তারপর গেটওয়ের পাতায় ফেরত পাঠায় ([[StorefrontController::payWith()]])। কেবল SSLCommerz আর bKash-এর
             *   নিজের ঠিকানা (live + sandbox)।
             * ⛔ বাকি সব বাইরের ঠিকানায় ফর্ম পাঠানো আগের মতোই বন্ধ।
             */
            "form-action 'self' https://wa.me https://api.whatsapp.com"
                .' https://securepay.sslcommerz.com https://sandbox.sslcommerz.com https://epay.sslcommerz.com'
                .' https://tokenized.pay.bka.sh https://tokenized.sandbox.bka.sh https://payment.bkash.com https://sandbox.payment.bkash.com'
                .' https://api.mynagad.com https://sandbox-ssl.mynagad.com:10061 http://sandbox.mynagad.com:10080',
            /*
             * ⭐ কমার্সের গ্যাপ ২৭ — পণ্যের পাতার ভিডিও: কেবল কুকি-ছাড়া YouTube আর Vimeo-র প্লেয়ার ([[ProductVideo::FRAMES]]);
             *   বাকি সব iframe আগের মতো কেবল নিজের।
             */
            /*
             * ⭐ `blob:` — বিলের পরে এই পাতাতেই ছাপা ([[print-frame.js]], মালিক ২১ ডিসেম্বর ২০২৬): PDF-টা blob করে আড়ালের ফ্রেমে খোলে।
             *   ⛔ `blob:` না থাকায় ফ্রেম আটকাত ("Framing 'blob:…' violates …"), আর ১–২ সেকেন্ড পরে ছাপা নতুন ট্যাবে খুলত — কাউন্টার
             *   থেকে চোখ সরত (rig মাপ, ২২ ডিসেম্বর ২০২৬)। ⓘ blob ঠিকানা কেবল এই পাতার নিজের স্ক্রিপ্টই বানাতে পারে — বাইরের কিছু নয়।
             */
            "frame-src 'self' blob: https://www.youtube-nocookie.com https://player.vimeo.com",
            "base-uri 'self'",
            "frame-ancestors 'self'",
            "object-src 'none'",
        ];
    }

    /** The LiveKit origin (`wss://host[:port]`), or '' when calls are not set up. */
    private function callServer(): string
    {
        $url = (string) config('services.livekit.url', '');
        $parts = $url === '' ? false : parse_url($url);

        if (! is_array($parts) || ! in_array($parts['scheme'] ?? '', ['wss', 'ws', 'https'], true) || empty($parts['host'])) {
            return '';
        }

        $hostPort = $parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');

        /*
         * ⭐ The call server's https twin too (24 Nov 2026, demo call test): when the signal socket fails, livekit-client
         * asks `https://<host>/rtc/validate` why — with only `wss:` allowed that fetch was refused, the reason was lost
         * ("server unreachable"), and the client never fell back to the server's older path. The call was then ended
         * as missed two seconds after it started, and the other side never rang.
         */
        $twin = match ($parts['scheme']) {
            'wss' => ' https://'.$hostPort,
            'ws' => ' http://'.$hostPort,
            default => '',
        };

        return $parts['scheme'].'://'.$hostPort.$twin;
    }

    public function handle(Request $request, Closure $next): Response
    {
        /*
         * ⛔ `$next()`-এর **আগে**, কারণ ভিউ রেন্ডার হওয়ার সময় ব্লেডগুলো
         * `@nonce` ডাকবে — তখন চিহ্নটা তৈরি হয়ে থাকতে হবে।
         *
         * ⚠️ আর `rotate()`, `nonce()` নয়: Octane বা কিউ-কর্মীতে
         * প্রক্রিয়াটা বেঁচে থাকে, আর তখন একই চিহ্ন সব অনুরোধে যেত।
         * ⓘ সেটা কিছুই ভাঙত না — কেবল সুরক্ষাটা নীরবে শূন্য হত।
         */
        $nonce = Csp::rotate();

        $response = $next($request);

        /*
         * ⛔ পরিবহনের হেডারগুলো CSP-র সুইচের **উপরে**।
         *
         * ⚠️ ২১ সেপ্টেম্বর ২০২৬: প্রথমে এগুলো নিচে বসানো হয়েছিল, আর
         * তাতে `ABOS_CSP=off` দিলে HSTS ও `nosniff` দুইটাই চুপচাপ চলে
         * যেত। ⓘ সুইচটা বানানো হয়েছিল *"CSP কোনো পাতা ভাঙছে"* অবস্থার
         * জন্য — তখন নিরাপত্তার বাকি দুইটাও সাথে নেভানোর কোনো কারণ নেই।
         *
         * ⭐ পরীক্ষাতেই ধরা পড়ল: পরীক্ষায় CSP বন্ধ থাকে, তাই হেডার
         * দুইটা আসেনি।
         */
        $this->hardenTransport($request, $response);
        $this->limitWhatTheBrowserShares($response);

        /*
         * ⛔ `config()`, `env()` নয় — ২৭ সেপ্টেম্বর ২০২৬।
         *
         * ⚠️ কনফিগ ক্যাশের পরে `env()` কেবল ডিফল্ট দেয়, তাই লাইভে
         * `ABOS_CSP=off` কোনোদিন পৌঁছাত না। ব্যাখ্যা `config/abos.php`-এ।
         */
        if (strtolower((string) config('abos.csp', 'on')) === 'off') {
            return $response;
        }

        /*
         * আগে থেকে বসানো থাকলে ছোঁয়া হয় না।
         *
         * সামনের প্রক্সি (nginx বা Caddy) একদিন নিজে একটা CSP বসালে
         * দুইটা হেডার একসাথে যেত, আর ব্রাউজার তখন **দুইটার মধ্যে
         * কড়াটা** মানে — ফল হত অপ্রত্যাশিতভাবে ভাঙা পর্দা।
         */
        if (! $response->headers->has('Content-Security-Policy')) {
            $response->headers->set('Content-Security-Policy', implode('; ', $this->policy($nonce)));
        }

        return $response;
    }

    /**
     * HTTPS-এই থাকতে বলা, আর ধরনটা আন্দাজ করতে মানা।
     *
     * ── ⛔ HSTS কী ঠেকায়, ২১ সেপ্টেম্বর ২০২৬ ───────────────────────────
     * ব্রাউজার প্রথমবার `http://` দিয়ে ঢোকে, সার্ভার `https://`-এ পাঠায়।
     * ⚠️ ঐ প্রথম অনুরোধটা খোলা যায় — কেউ মাঝপথে বসে থাকলে সে ওটাই ধরে,
     * আর সেশন কুকিটা নিয়ে যায়। ⓘ HSTS বলে দেয় *"এই ঠিকানায় আর কখনো
     * http নয়"*, তাই দ্বিতীয়বার থেকে ব্রাউজার নিজেই খোলা পথে যায় না।
     *
     * ── ⚠️ `preload` কেন নেই ────────────────────────────────────────
     * ওটা ব্রাউজারের ভিতরে বেক হওয়া তালিকা, আর **ফেরার পথ নেই** —
     * সাবডোমেইনের কোনোটা কোনোদিন http-এ লাগলে মাসখানেক অচল থাকত।
     * ⓘ `includeSubDomains`ও সেই কারণেই নয়: এখানে একটাই হোস্ট।
     *
     * ── ⛔ কেবল সত্যিকারের HTTPS-এ ─────────────────────────────────────
     * উন্নয়নে `http://localhost`-এ হেডারটা বসালে ব্রাউজার ঐ হোস্টটাকে
     * চিরকালের জন্য https বলে ধরত, আর তখন স্থানীয় কাজ বন্ধ হয়ে যেত —
     * আর সারানোর একমাত্র পথ ব্রাউজারের ভিতরের তালিকা হাতে মোছা।
     */
    private function hardenTransport(Request $request, Response $response): void
    {
        /*
         * ⓘ `nosniff` এখানে, আলাদা মিডলওয়্যারে নয় — দুইটাই "ব্রাউজার
         * যেন নিজে থেকে কিছু ধরে না নেয়" জাতের নিয়ম, আর দুই জায়গায়
         * লিখলে একদিন একটা বসত আর অন্যটা নয়।
         */
        if (! $response->headers->has('X-Content-Type-Options')) {
            $response->headers->set('X-Content-Type-Options', 'nosniff');
        }

        if (! $request->secure() || $response->headers->has('Strict-Transport-Security')) {
            return;
        }

        $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
    }

    /**
     * ব্রাউজার কী বাইরে পাঠাবে না, আর কোন যন্ত্রে হাত দেবে না।
     *
     * ── কেন, ২৭ সেপ্টেম্বর ২০২৬ ─────────────────────────────────────
     * নিরীক্ষায় লাইভের হেডারে দুইটাই অনুপস্থিত। ⓘ উপরের মন্তব্যে লেখা
     * "Referrer-Policy বসানো ছিল" — অ্যাপ কোনোদিন বসায়নি, তাই সেটা
     * সার্ভারের হাতে ছিল, আর সার্ভার বদলালে নীরবে চলে যায়। ⭐ এখন অ্যাপ
     * নিজেই বসায়, HSTS-এর মতোই CSP-র সুইচের **উপরে**।
     *
     * ── Referrer-Policy ─────────────────────────────────────────────
     * ⚠️ ডিফল্টে ব্রাউজার বাইরের লিংকে (WhatsApp, ব্যাংকের সাইট) পুরো
     * ঠিকানা পাঠাতে পারে — `?customer=…&from=…` সহ, আর আমাদের ঠিকানায়
     * কোম্পানি ও গ্রাহকের পরিচয় থাকে। `strict-origin-when-cross-origin`
     * বাইরে কেবল ডোমেইনটা পাঠায়, ভিতরে পুরোটা — নিজের পাতার "ফিরে যান"
     * যুক্তি অক্ষত থাকে।
     *
     * ── Permissions-Policy ──────────────────────────────────────────
     * মাপা হয়েছে (২৭ সেপ্টেম্বর): কোনো পর্দা ক্যামেরা, মাইক, অবস্থান,
     * পেমেন্ট, USB/সিরিয়াল/ব্লুটুথ বা গতি-সেন্সর চায় না — কোডে
     * `getUserMedia` বা `geolocation` একবারও নেই; হাজিরা পর্দায় অবস্থান
     * নেই। ⓘ কাগজ স্ক্যান (`scanner.js`) ছবি নেয় `<input type="file">`
     * থেকে — ফোন নিজের ক্যামেরা অ্যাপ খোলে, আর `camera=()` ঐ পথ আটকায় না।
     * ⛔ তাই সবগুলো বন্ধ — একটা ঢুকে পড়া স্ক্রিপ্ট ক্যামেরা চাইলে মানুষ
     * ভাবতেন ERP-ই চাইছে।
     *
     * ⓘ কেবল `fullscreen=(self)` খোলা: পর্দার খোলস (`shell.js`)
     * `requestFullscreen()` ডাকে। ⚠️ কোনোদিন হাজিরায় অবস্থান বা ক্যামেরায়
     * বারকোড এলে এখানে সেই একটা যন্ত্রকে `(self)` দিতে হবে — নাহলে
     * ব্রাউজার অনুমতি না চেয়েই নীরবে "না" বলবে।
     *
     * ⓘ আগে থেকে বসানো থাকলে ছোঁয়া হয় না — CSP-র একই কারণে।
     */
    private function limitWhatTheBrowserShares(Response $response): void
    {
        if (! $response->headers->has('Referrer-Policy')) {
            $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        }

        if (! $response->headers->has('Permissions-Policy')) {
            $response->headers->set('Permissions-Policy', implode(', ', [
                // ⭐ the messenger's video call — own site only (owner "ok", 21 Nov 2026); `()` made the browser say no
                //   without asking. ⓘ The scanner's file-input camera never needed it.
                'camera=(self)',
                // ⓘ screen share in a call — own site only
                'display-capture=(self)',
                // ⭐ কোপাইলটের মাইক — কেবল নিজের সাইট (মালিক, ১৩ নভেম্বর ২০২৬: "মাইক্রোফোনে চাপ দিলে দেখা যায় মাইক্রোফোন নট অ্যালাউ")।
                //   ⓘ `()` থাকলে ব্রাউজার অনুমতি না চেয়েই "না" বলত; এখন প্রথমবার মাইক চাপলে একবার জিজ্ঞেস করে। বাইরের ফ্রেম পায় না।
                'microphone=(self)',
                // ⭐ নিজের পাতা কেবল — লগইনে লোকেশন চাওয়া, ঢোকার খাতার জন্য (মালিক, ১ অক্টোবর ২০২৬; [[LoginPlace]])
                'geolocation=(self)',
                'payment=()',
                'usb=()',
                'serial=()',
                'bluetooth=()',
                'hid=()',
                'accelerometer=()',
                'gyroscope=()',
                'magnetometer=()',
                // ⛔ display-capture একবারই — উপরে `(self)`; দ্বিতীয় `()` শেষে বসে আগেরটা মুছে দিত (চূড়ান্ত নিরীক্ষা, ২৪ ডিসেম্বর ২০২৬)
                'browsing-topics=()',
                'fullscreen=(self)',
            ]));
        }
    }
}
