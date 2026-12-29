<?php

declare(strict_types=1);

namespace App\Core\Engines\Print;

use App\Core\Services\BranchSettings;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\PaperLanguage;
use App\Models\Company;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use RuntimeException;
use setasign\Fpdi\PdfParser\StreamReader;

/**
 * ছাপার একমাত্র পথ — প্ল্যান সেকশন ২.২, পঞ্চম engine।
 *
 * ছয়টা ডকুমেন্ট × তিনটা কাগজ × দুই ভাষা = ৩৬ রকম। ছত্রিশটা টেমপ্লেট হাতে
 * লেখা মানে একটা ফিল্ড যোগ করতে ছত্রিশ জায়গায় হাত দেওয়া, আর তার একটাতে
 * ভুল হলে সেটা ধরা পড়বে যখন কোনো গ্রাহক ভুল রসিদ নিয়ে ফিরে আসবে।
 *
 * তাই টেমপ্লেট একটাই প্রতি ডকুমেন্টে। কাগজ বদলালে CSS বদলায়, ভাষা বদলালে
 * lang ফাইল — মার্কআপ নয়।
 *
 * mPDF, DomPDF নয়: Phase 0-তে প্রমাণ করা হয়েছে DomPDF বাংলা যুক্তাক্ষর
 * ভাঙে আর mPDF ভাঙে না।
 */
final class PrintEngine
{
    public function __construct(private readonly SettingsService $settings) {}

    /**
     * একটা ডকুমেন্ট ছাপো।
     *
     * @param  array<string, mixed>  $data
     */
    public function render(
        string $template,
        array $data,
        string $paper = PaperSize::A4,
        ?string $locale = null,
        ?Company $company = null,
        ?string $watermark = null,

        /*
         * ⭐ কোন কাগজের সুইচগুলো মানা হবে — ২২ সেপ্টেম্বর ২০২৬।
         *
         * ⚠️ নাল মানে *"এই কাগজ এখনো সুইচের আওতায় আসেনি"*, আর তখন
         * [[PrintProfile::everything()]] — সব চালু, কোনো সেটিং পড়া হয়
         * না। ⛔ এখানে চুপচাপ `'invoice'` ধরে নিলে বিলের একটা সুইচ বন্ধ
         * করামাত্র ভাউচার ও বেতনশিটের কাগজও বদলে যেত।
         */
        ?string $profile = null,

        /*
         * ⭐ মাপ % — `null` মানে অনুরোধের `?scale=` ([[PrintScale::fromRequest()]]), সেটাও না থাকলে স্বয়ংক্রিয়।
         * ⓘ থার্মালে মাপ নেই — রোল নিজের মাপেই লম্বা হয়।
         */
        ?int $scale = null,
    ): string {
        $size = PaperSize::of($paper);
        // ⭐ ডাকা জায়গা না বললে কাগজের ভাষা — ছাপার মেনুর বাছাই, নয়তো কোম্পানির (চেকলিস্ট ভা-১৬, [[PaperLanguage]])
        $locale = $locale ?? PaperLanguage::for();
        $company = $this->withInvoiceLogo($company ?? $this->currentCompany());

        $view = $this->resolveTemplate($template);

        // ভাষাটা সাময়িকভাবে বদলানো হয়, তারপর ফেরত — নাহলে একটা ইনভয়েস
        // বাংলায় ছাপার পর বাকি রিকোয়েস্টটাও বাংলা হয়ে যেত, এমনকি
        // ব্যবহারকারী ইংরেজিতে কাজ করলেও।
        $previous = app()->getLocale();
        app()->setLocale($locale);

        try {
            $html = View::make($view, [
                ...$data,
                'company' => $company,
                'paper' => $size,
                'locale' => $locale,
                'settings' => $this->settings,
                'profile' => $profile === null
                    ? PrintProfile::everything()
                    : PrintProfile::for($profile, $this->settings),
            ])->render();
        } finally {
            app()->setLocale($previous);
        }

        return $this->toPdf($html, $size, $data['title'] ?? $template, $watermark,
            $scale === null ? app(PrintScale::class)->fromRequest() : PrintScale::requested($scale));
    }

    /**
     * ⭐ কয়েক পাতার কাগজ — এক পাতায় আঁটানো নয় (হিসাব বিবরণী, মালিক, ১৫ নভেম্বর ২০২৬: "৫ বছরের লেজার … সব পাতা")।
     *
     * ⛔ [[render()]] দুই পাতার বেশি হলে [[fitOnOnePage()]] লেখা ছোট করে এক পাতায় আঁটায় — ৪৭ পাতার খাতা তাতে পড়াই যেত না।
     * এখানে লেখা ১০০%-এ, যত পাতা লাগে তত; পাতা ভাগ কাগজের ছাঁচ নিজেই করে (`<pagebreak />`)। ⓘ পাতার মার্জিন ছাঁচ বলে দেয়
     * (`$margin`, মিমি) — খাতায় কাগজ বাঁচাতে কম।
     *
     * @param  array<string, mixed>  $data
     * @return array{pdf: string, pages: int}
     */
    public function renderDocument(string $template, array $data, string $paper = PaperSize::A4, ?string $locale = null,
        ?Company $company = null, ?float $margin = null): array
    {
        $size = PaperSize::of($paper);
        $locale = $locale ?? PaperLanguage::for();
        $company = $this->withInvoiceLogo($company ?? $this->currentCompany());
        $view = $this->resolveTemplate($template);

        $previous = app()->getLocale();
        app()->setLocale($locale);

        try {
            $html = View::make($view, [
                ...$data,
                'company' => $company,
                'paper' => $size,
                'locale' => $locale,
                'settings' => $this->settings,
                'profile' => PrintProfile::everything(),
            ])->render();
        } finally {
            app()->setLocale($previous);
        }

        $mpdf = $this->newMpdf($size);

        if ($margin !== null) {
            $mpdf->SetMargins($margin, $margin, $margin);
            $mpdf->SetAutoPageBreak(true, $margin);
        }

        $mpdf->SetTitle((string) ($data['title'] ?? $template));
        $mpdf->SetCreator('UBOS');
        self::roomForBigPapers();
        $mpdf->WriteHTML($html);

        return ['pdf' => $mpdf->Output('', Destination::STRING_RETURN), 'pages' => count($mpdf->pages)];
    }

    /**
     * ⓘ লেখার চওড়া, মিমি — কাগজের নিজের ফন্টে (বাংলা যুক্তাক্ষরসহ)। পাতা ভাগ করার আগে কোন সারি কয় লাইনে ভাঙবে তা মাপতে।
     */
    public function textWidth(string $text, float $sizePt, bool $bold = false): float
    {
        $mpdf = $this->measurer ??= $this->newMpdf(PaperSize::of(PaperSize::A4));
        $mpdf->SetFont('hindsiliguri', $bold ? 'B' : '', $sizePt);

        return (float) $mpdf->GetStringWidth($text);
    }

    private ?Mpdf $measurer = null;

    /**
     * ⭐ নমুনা — PDF নয়, হুবহু সেই HTML.
     *
     * ── ⭐ মালিকের নির্দেশ, ২৩ সেপ্টেম্বর ২০২৬ ────────────
     * *"print e invoice template vew kore deke select korar bebosta koro.
     * zate age sample dekha zay tarpor select kora zay"*।
     *
     * ── ⚠️ কেন PDF নয় ─────────────────────────────────────
     * তেরোটা রূপের তেরোটা PDF বানানো মানে mPDF তেরোবার চালানো,
     * আর পড়ার জন্য প্রতিটার দরকার একটা করে PDF দেখার যন্ত্র। ⛔ ফোনে
     * একটা পাতায় তেরোটা PDF দর্শক খুললে পাতাটাই খুলত না।
     *
     * ℹ HTML-টা একই লেআউট, একই CSS, একই ব্লেড — অর্থাৎ যা
     * দেখা যায় তাই ছাপা হয়। ⚠️ নমুনার জন্য আলাদা একটা ছান্চ লিখলে
     * সেটা একদিন আসল কাগজ থেকে সরে যেত, আর মালিক একটা দেখে আরেকটা
     * পেতেন — যে ভুলটা ধরা পড়ত কেবল ছাপার পরে।
     *
     * @param  array<string, mixed>  $data
     */
    public function preview(
        string $template,
        array $data,
        string $paper,
        PrintProfile $profile,
        ?string $locale = null,
        ?Company $company = null,
    ): string {
        $size = PaperSize::of($paper);
        // ⭐ নমুনাও আসল ছাপার নিয়মে — ছাপার মেনুর বাছাই (`?lang`) মানে ([[render()]]-এর একই, ভা-১৬); ⛔ আগে সবসময় পর্দার ভাষা,
        // তাই "English" নমুনায় বাংলা নোট আর সইয়ের ঘর
        $locale = $locale ?? PaperLanguage::for();
        $company = $this->withInvoiceLogo($company ?? $this->currentCompany());

        $view = $this->resolveTemplate($template);

        $previous = app()->getLocale();
        app()->setLocale($locale);

        try {
            $html = View::make($view, [
                ...$data,
                'company' => $company,
                'paper' => $size,
                'locale' => $locale,
                'settings' => $this->settings,
                'profile' => $profile,
            ])->render();
        } finally {
            app()->setLocale($previous);
        }

        // ⛔ not $company->name: Company::name() is a method, and reading it as a property threw (voucher sample 500 on demo, 7 Dec)
        $title = $data['doc']->title ?? $data['title'] ?? null;
        // ⓘ নমুনার ছবিও কাগজের মতো মোটা — পর্দায় যা দেখা, রোলে তা-ই আসে
        $html = $this->inkedForRoll($html, $size);

        return self::named($html,$locale, is_string($title) && $title !== '' ? $title : (string) config('app.name'));
    }

    /**
     * ⓘ A paper template is a fragment (styles + the sheet) — the PDF engine needs no more. Shown on its own in a
     * browser (the sample cards, the print-control preview) it had no language and no title, so a screen reader could
     * not tell what it was or how to read it (axe html-has-lang + document-title on 7 sample pages, ERP audit 7 Dec 2026).
     * ⛔ No DOCTYPE: that would switch the sheet from quirks to standards mode and move the designs by pixels.
     */
    public static function named(string $html, string $locale, string $title): string
    {
        // ⓘ email_off: Cloudflare (in front of demo/live) rewrites e-mail addresses into "[email protected]" + a decoding
        //   script; the sample cards are sandboxed iframes without scripts, so the letterhead showed "[email protected]" and
        //   each card logged a blocked-script error. These two comments are Cloudflare's own "leave this alone" markers.
        if (stripos($html, '<html') !== false) {
            return $html; // a whole document already: left exactly as it is
        }

        return '<html lang="'.e($locale).'"><head><meta charset="utf-8"><title>'.e($title).'</title></head>'
            .'<!--email_off-->'.$html.'<!--/email_off--></html>';
    }

    /**
     * ছাপার ভাষা ডকুমেন্টের সাথে সেভ করা থাকে (সেকশন ১৮.৫)।
     *
     * গ্রাহক বাংলায় ইনভয়েস পেলে পুনঃপ্রিন্টেও বাংলাই আসতে হবে — নাহলে
     * দুইটা কাগজ দেখতে দুই রকম, আর কোনটা আসল সেই প্রশ্ন ওঠে।
     */
    public function renderAsIssued(
        string $template,
        array $data,
        string $paper,
        ?string $issuedLocale,
    ): string {
        return $this->render($template, $data, $paper, $issuedLocale);
    }

    /** @return list<string> কোন কোন কাগজে এই ডকুমেন্ট ছাপা যায় */
    public function papersFor(string $template): array
    {
        // রিপোর্ট থার্মালে ছাপা অর্থহীন — ৫৮mm-এ ট্রায়াল ব্যালেন্স পড়া যায় না।
        return str_starts_with($template, 'report.')
            ? [PaperSize::A4]
            : PaperSize::all();
    }

    private function resolveTemplate(string $template): string
    {
        // মডিউল নিজের টেমপ্লেট নিজের ফোল্ডারে রাখে (সেকশন ১৯.১), তাই
        // "accounts::print.voucher" রূপে আসে। কোরের নিজের টেমপ্লেটও আছে।
        $candidates = [$template, 'print.'.$template];

        foreach ($candidates as $candidate) {
            if (View::exists($candidate)) {
                return $candidate;
            }
        }

        throw new RuntimeException(
            "No print template found for '{$template}'. Looked for: ".implode(', ', $candidates).'.'
        );
    }

    /**
     * থার্মাল রসিদ ঠিক যতটুকু লাগে ততটুকু লম্বা।
     *
     * mPDF-কে পাতার উচ্চতা তৈরির সময়েই দিতে হয়, অথচ কতটুকু লাগবে সেটা
     * লেখার পরেই জানা যায়। তাই দুইবার: প্রথমবার লম্বা পাতায় লিখে মেপে
     * নেওয়া, দ্বিতীয়বার মাপমতো পাতায়।
     *
     * এটা না করলে দুই লাইনের রসিদও তিন মিটার কাগজ খেয়ে ফেলত — রোল
     * প্রিন্টার থামে না, সে যতটুকু পাতা তত ছাপে।
     */
    private function toThermalPdf(string $html, PaperSize $size, string $title): string
    {
        $html = $this->inkedForRoll($html, $size);
        $measure = $this->newMpdf($size, $size->format[1]);
        self::roomForBigPapers();
        $measure->WriteHTML($html);

        // মাপা উচ্চতা + নিচের মার্জিন + কাটার জন্য একটু বাড়তি
        $used = $measure->y + $size->margin + 4;

        return $this->write($this->newMpdf($size, max($used, 40)), $html, $title);
    }

    /**
     * ⭐ মালিক, ১৮ ডিসেম্বর ২০২৬: থার্মালের লেখা চিকন, প্রিন্টারে স্পষ্ট আসে না — সব নকশায় মোটা আর একটু বড়।
     *
     * ⓘ এক জায়গায়, তাই রসিদ/বিল/চালান/ভাউচার/অর্ডারের প্রতিটা থার্মাল নকশা একসাথে বদলায়। কেবল রসিদের রোল (৩৮–১১২মিমি) —
     * স্টিকার (৩৮x২৫ ইত্যাদি) মালিক আলাদা করে মাপ ঠিক করেছেন, ওগুলো ছোঁয়া হয় না।
     */
    private function inkedForRoll(string $html, PaperSize $size): string
    {
        if (! in_array($size->name, PaperSize::receiptRolls(), true)) {
            return $html;
        }

        /*
         * ⛔ কেবল নকশার ভেতরে — `style="…"` আর `<style>…</style>`। গোটা HTML-এ চালালে লেখা ("12pt" নামের পণ্য)
         *   আর base64 ছবিও (QR, EFD-এর ভ্যাট QR: base64-এ "+12pt/" থাকতে পারে) বদলে যেত — ছবি ভাঙত।
         * ⓘ সরু রোলে (≤৬০মিমি, ছাপার জায়গা ~৪৮মিমি) বড় অঙ্ক nowrap — ×১.১৫-এ টাকার ঘর কাগজ ছাড়াত।
         *   তাই সেখানে ১৬pt-এর উপরে বাড়ে না (আগে যা ১৬pt-এর বেশি ছিল, তা যেমন ছিল); ৮০মিমি আর চওড়ায় পুরো ×১.১৫।
         */
        $narrow = (int) $size->name <= 60;
        $scale = function (string $css) use ($narrow): string {
            $css = (string) preg_replace_callback('/(?<![\w.])(\d+(?:\.\d+)?)pt\b/', function ($m) use ($narrow) {
                $was = (float) $m[1];
                $now = max($was * 1.15, 7.5);
                if ($narrow) {
                    $now = min($now, max($was, 16.0));
                }

                return round($now, 1).'pt';
            }, $css);

            return (string) preg_replace('/font-weight:\s*(normal|300|400|500)\b/i', 'font-weight: bold', $css);
        };
        $html = (string) preg_replace_callback('/(<style\b[^>]*>)(.*?)(<\/style>)/is', fn ($m) => $m[1].$scale($m[2]).$m[3], $html);
        $html = (string) preg_replace_callback('/(\sstyle=)(["\'])(.*?)\2/is', fn ($m) => $m[1].$m[2].$scale($m[3]).$m[2], $html);
        $ink = '<style>body, div, p, span, table, th, td, li, b, strong, small { font-weight: bold; }</style>';

        return str_contains($html, '</head>') ? str_replace('</head>', $ink.'</head>', $html) : $ink.$html;
    }

    private function toPdf(string $html, PaperSize $size, string $title, ?string $watermark = null, ?int $scale = null): string
    {
        if ($size->isThermal) {
            /*
             * থার্মালে জলছাপ নয়।
             *
             * রোল প্রিন্টার তাপ দিয়ে ছাপে -- ধূসর বলে কিছু নেই, সব
             * কালো। জলছাপ বসালে ওটা লেখার উপর দিয়েই যেত আর কাগজটা
             * পড়াই যেত না। উপরের বাক্সটা ওখানেও থাকে, আর ৫৮mm কাগজে
             * ওটাই যথেষ্ট -- এত ছোট কাগজে বাক্সটা এড়ানোর উপায় নেই।
             */
            return $this->toThermalPdf($html, $size, $title);
        }

        /*
         * ⭐ লেবেল স্টিকার: এক পাতা = এক স্টিকার (১৩ ডিসেম্বর ২০২৬)। ⛔ এক পাতায় আঁটানো (fitOnOnePage) এখানে ভুল —
         * ত্রিশটা স্টিকার ছোট করে একটার মধ্যে ঢুকিয়ে দিত। জলছাপও নয়, স্টিকারে জায়গা নেই।
         */
        if ($size->isLabel) {
            return $this->write($this->newMpdf($size), $html, $title);
        }

        $mpdf = $this->newMpdf($size);

        if ($watermark !== null && $watermark !== '') {
            /*
             * বাতিল কাগজের গায়ে কোনাকুনি জলছাপ।
             *
             * ---- কেন উপরের বাক্সটা যথেষ্ট নয়, ৩০ আগস্ট ২০২৬ ----
             * বাতিল ভাউচারে উপরে একটা বাক্সে "বাতিল" লেখা ওঠে, আর
             * সেটা ১৪ আগস্ট HP-র ধরা একটা ভুলের সমাধান ছিল।
             *
             * কিন্তু উপরের একটা বাক্স কাগজের **একটা কোণে** থাকে: ভাঁজ
             * করলে ঢাকা পড়ে, ফটোকপিতে কেটে ফেলা যায়, আর স্ক্যান করে
             * উপরের অংশটুকু বাদ দিলে বাকিটা হুবহু বৈধ একটা কাগজ।
             *
             * জলছাপ লেখার **উপর দিয়ে** যায়, তাই কেটে বাদ দিলে
             * সংখ্যাগুলোও যায়। ওটাই আসল পার্থক্য।
             *
             * mPDF-এর নিজের ব্যবস্থা ব্যবহার করা হয়, CSS ঘুরিয়ে নয় --
             * ঘোরানো লেখা mPDF-এ পাতার প্রবাহ নষ্ট করে, আর জলছাপটা
             * তখন সারির মাঝখানে জায়গা দখল করত।
             */
            $mpdf->SetWatermarkText($watermark);
            $mpdf->showWatermarkText = true;

            /*
             * হালকা, কিন্তু অস্বীকার করার মতো নয়।
             *
             * mPDF-এর ডিফল্ট এত ফিকে যে ফটোকপিতে হারিয়ে যায়, আর
             * হারানো জলছাপ না-থাকার সমান।
             */
            $mpdf->watermarkTextAlpha = 0.12;
        }

        /*
         * ⭐ মাপ % — মালিকের বাছাই (খ), ১ অক্টোবর ২০২৬ ([[PrintScale]])।
         *
         * ⓘ না দিলে আগে ১০০%-এ আঁকা; এক পাতায় হলে সেটাই, আর বেশি হলে [[fitOnOnePage()]] এক পাতায় আঁটে এমন
         * সবচেয়ে বড় মাপ খোঁজে (৯৫ → ৬০)। ⚠️ HTML একবারই তৈরি (ডাটাবেস বা ছাপার গোনা আবার ছোঁয় না) — কেবল
         * কাল্পনিক পাতার মাপ বদলায়।
         *
         * ── ⛔→⭐ স্পষ্ট মাপেও দুই পাতা — মালিক, ৩ অক্টোবর ২০২৬ ─────────────────────────────────
         * *"etar print scale custom korle zate dui pristha ek pataay print hoy seta bolecilam but hoyni"*। ⓘ আগে স্পষ্ট
         * মাপ সবসময় জিতত — ৯০% বললে ৯০%, কাগজ দুই পাতায় গেলেও। ⭐ এখন ছোট করার মাপ (≤ ১০০) মানে "এই মাপ, বা
         * এক পাতায় আঁটতে যতটা লাগে ততটা ছোট": উপচালে ৫ ধাপে [[PrintScale::MIN]] পর্যন্ত নামে, আর বসানো মাপ
         * স্বয়ংক্রিয় বলে লেখা হয়। ⓘ বড় করার মাপ (> ১০০) আগের মতোই কয়েক পাতায় — বড় লেখাই সেখানে চাওয়া।
         */
        if ($scale !== null && $scale !== PrintScale::NORMAL) {
            [$pdf, $pages, $used] = $this->laidOut($html, $size, $scale);

            if ($pages > 1 && $scale < PrintScale::NORMAL) {
                $fitted = $this->fitOnOnePage($html, $size, $title, $watermark, $used * (PrintScale::NORMAL / $scale) ** 2,
                    $scale - PrintScale::STEP, PrintScale::MIN);

                if ($fitted !== null) {
                    return $fitted;
                }
            }

            app(PrintScale::class)->settle($scale, false);

            return $this->placed($pdf, $size, $title, $watermark, self::numbersItself($html));
        }

        $mpdf->SetTitle($title);
        $mpdf->SetCreator('UBOS');
        self::roomForBigPapers();
        $mpdf->WriteHTML($html);

        if (count($mpdf->pages) > 1) {
            $fitted = $this->fitOnOnePage($html, $size, $title, $watermark, $this->pagesUsed($mpdf, $size),
                PrintScale::AUTO_FROM, $scale === null ? PrintScale::AUTO_FLOOR : PrintScale::MIN);

            if ($fitted !== null) {
                return $fitted;
            }
        }

        app(PrintScale::class)->settle(PrintScale::NORMAL, $scale === null);

        if (! self::numbersItself($html)) {
            $this->numberThePages($mpdf, $size);
        }

        return $mpdf->Output('', Destination::STRING_RETURN);
    }

    /** ⓘ কিছু ছাঁচ (তালিকা, মাস বন্ধ) নিজের মাথায় পাতার নম্বর লেখে — সেখানে আবার নয় */
    private static function numbersItself(string $html): bool
    {
        return str_contains($html, '{PAGENO}');
    }

    /**
     * ⭐ একাধিক পাতা হলে প্রতিটার নিচে "2 / 3" — আলাদা হয়ে গেলে বা একটা হারালে বোঝা যায় (নিরীক্ষা ১৮ অক্টোবর, অংশ ৭)।
     *
     * ⓘ এক পাতার কাগজে কিছু লেখা হয় না। নম্বরটা কিনারার ভেতরে বসে, তাই কাগজের লেখা এক চুলও সরে না, আর পাতা ভাঙাও বদলায় না।
     */
    private function numberThePages(Mpdf $mpdf, PaperSize $size): void
    {
        $pages = count($mpdf->pages);

        if ($pages < 2) {
            return;
        }

        [$width, $height] = $this->sheet($size);

        for ($page = 1; $page <= $pages; $page++) {
            $text = $page.' / '.$pages;
            $mpdf->page = $page;
            // ⓘ শেষেরটা `true` — প্রতিটা পাতা নিজের হরফ নিজে বলে, নইলে আগের পাতার শেষ হরফ ধরে নিত
            $mpdf->SetFont('', '', 8, true, true);
            $mpdf->SetTextColor(90);
            $mpdf->WriteText(($width - $mpdf->GetStringWidth($text)) / 2, $height - max(2.5, $size->margin / 2), $text);
        }
    }

    /**
     * এক পাতায় আঁটে এমন সবচেয়ে বড় মাপ (`$from` → `$floor`, ৫ ধাপে) — না আঁটলে `null`, আর তখন ডাকা মাপে কয়েক পাতা।
     *
     * ⓘ স্বয়ংক্রিয়ে ৯৫ → ৬০; স্পষ্ট ছোট মাপে (মালিক, ৩ অক্টোবর ২০২৬) সেই মাপের এক ধাপ নিচ → [[PrintScale::MIN]]।
     * `$used` সবসময় ১০০%-এর হিসাবে — কত পাতা জুড়ে, শেষ পাতার ভরা অংশসহ ([[pagesUsed()]])।
     *
     * ⓘ ক্ষেত্রফল মাপের বর্গে ছোট হয়: ১.৪ পাতার কাগজ ৮৫%-এ ~১.০১। তাই আগে আন্দাজ, তারপর সেখান থেকে নিচে —
     * প্রতিটা চেষ্টা একটা পুরো আঁকা, আট বার আঁকার বদলে সাধারণত এক-দুইবার। ⛔ তলার মাপেও যে কাগজ আঁটার আশা
     * নেই (৬০%-এ ০.৩৬-এর বেশি ভাগ দুই পাতার উপরে), সেখানে চেষ্টাই হয় না — ১২০ সারির বিল তাই আগের মতোই দ্রুত।
     */
    private function fitOnOnePage(
        string $html,
        PaperSize $size,
        string $title,
        ?string $watermark,
        float $used,
        int $from = PrintScale::AUTO_FROM,
        int $floor = PrintScale::AUTO_FLOOR,
    ): ?string {
        if ($used * ($floor / 100) ** 2 > 1.05) {
            return null;
        }

        $guess = (int) (floor(100 / sqrt($used) / PrintScale::STEP) * PrintScale::STEP) + PrintScale::STEP;

        foreach (range($from, $floor, -PrintScale::STEP) as $try) {
            if ($try > $guess) {
                continue;
            }

            [$pdf, $pages] = $this->laidOut($html, $size, $try);

            if ($pages === 1) {
                app(PrintScale::class)->settle($try, true);

                return $this->placed($pdf, $size, $title, $watermark);
            }
        }

        return null;
    }

    /**
     * কাগজটা কত পাতা জুড়ে — শেষ পাতার ভরা অংশসহ (যেমন ১.৪)। ⓘ `$factor` — কাল্পনিক পাতার ভাগ ([[laidOut()]]);
     * উত্তর সেই পাতার হিসাবে।
     */
    private function pagesUsed(Mpdf $mpdf, PaperSize $size, float $factor = 1.0): float
    {
        $body = ($this->sheet($size)[1] - 2 * $size->margin) * $factor;
        $last = $body > 0 ? max(0.0, min(1.0, ($mpdf->y - $size->margin * $factor) / $body)) : 1.0;

        return count($mpdf->pages) - 1 + $last;
    }

    /**
     * কাল্পনিক পাতায় আঁকা — কাগজ ÷ মাপ (৮৫% হলে A4 ÷ ০.৮৫, ২০০% হলে A4 ÷ ২), কিনারাও একই ভাগে, যাতে আসল
     * কাগজে বসালে কিনারা ঠিক আগের মতো থাকে।
     *
     * @return array{0: string, 1: int, 2: float} PDF, তার পাতার সংখ্যা, আর কত পাতা জুড়ে ([[pagesUsed()]])
     */
    private function laidOut(string $html, PaperSize $size, int $scale): array
    {
        $factor = PrintScale::NORMAL / $scale;
        $mpdf = $this->newMpdf($size, null, $factor);
        self::roomForBigPapers();
        $mpdf->WriteHTML($html);

        return [$mpdf->Output('', Destination::STRING_RETURN), count($mpdf->pages), $this->pagesUsed($mpdf, $size, $factor)];
    }

    /**
     * কাল্পনিক পাতাগুলো আসল কাগজে, মাপমতো — mPDF-এর নিজের FPDI দিয়ে ([[Mpdf::useTemplate()]])।
     *
     * ⓘ পাতাটা ছবি নয়, হুবহু PDF-এর লেখা: বাংলা যুক্তাক্ষর, বাছাই করা যায় এমন লেখা, সব থাকে। ⭐ জলছাপ বসে শেষ
     * কাগজে, প্রতিটা পাতায় — [[toPdf()]]-এর একই কারণে, একই হালকা ভাবে।
     */
    private function placed(string $virtual, PaperSize $size, string $title, ?string $watermark, bool $numbered = false): string
    {
        $out = $this->newMpdf($size);

        if ($watermark !== null && $watermark !== '') {
            $out->SetWatermarkText($watermark);
            $out->showWatermarkText = true;
            $out->watermarkTextAlpha = 0.12;
        }

        $out->SetTitle($title);
        $out->SetCreator('UBOS');

        $pages = $out->setSourceFile(StreamReader::createByString($virtual));

        for ($page = 1; $page <= $pages; $page++) {
            if ($page > 1) {
                $out->AddPage();
            }

            $out->useTemplate($out->importPage($page), 0, 0, ...$this->sheet($size));
        }

        if (! $numbered) {
            $this->numberThePages($out, $size);
        }

        return $out->Output('', Destination::STRING_RETURN);
    }

    /**
     * কাগজের মাপ mm-এ — A4/A5 নাম হিসেবে থাকে, থার্মাল সংখ্যায়।
     *
     * @return array{0: float, 1: float}
     */
    private function sheet(PaperSize $size): array
    {
        if (is_array($size->format)) {
            return [$size->format[0], $size->format[1]];
        }

        return match (strtoupper($size->format)) {
            'A5' => [148.0, 210.0],
            'A4-L' => [297.0, 210.0],
            'LETTER' => [215.9, 279.4],
            default => [210.0, 297.0],
        };
    }

    /**
     * @param  float|null  $height  থার্মালে মাপা উচ্চতা; A4-তে null, কারণ
     *                              সেখানে মাপটা কাগজের নিজের।
     */
    private function newMpdf(PaperSize $size, ?float $height = null, float $factor = 1.0): Mpdf
    {
        // ⓘ `$factor` — মাপ %-এর কাল্পনিক পাতা ([[laidOut()]]); ১ মানে আসল কাগজ
        return new Mpdf([
            'mode' => 'utf-8',
            'format' => match (true) {
                $height !== null => [$size->format[0], $height],
                $factor === 1.0 => $size->format,
                default => [$this->sheet($size)[0] * $factor, $this->sheet($size)[1] * $factor],
            },
            'margin_left' => $size->margin * $factor,
            'margin_right' => $size->margin * $factor,
            'margin_top' => $size->margin * $factor,
            'margin_bottom' => $size->margin * $factor,
            'default_font_size' => $size->fontSize,
            'default_font' => 'hindsiliguri',
            'tempDir' => storage_path('framework/cache'),
            'fontDir' => $this->fontDirs(),
            'fontdata' => $this->fontData(),
        ]);
    }

    private function write(Mpdf $mpdf, string $html, string $title): string
    {
        $mpdf->SetTitle($title);
        $mpdf->SetCreator('UBOS');
        self::roomForBigPapers();
        $mpdf->WriteHTML($html);

        return $mpdf->Output('', Destination::STRING_RETURN);
    }

    /**
     * ⓘ কাগজের নিজের mPDF যাঁরা বানান (চেকের পাতা — [[ChequePrinter]]) — একই ফন্ট, যাতে বাংলা নামও ভাঙে না।
     *
     * @return array{fontDir: list<string>, fontdata: array<string, mixed>}
     */
    public function fonts(): array
    {
        return ['fontDir' => $this->fontDirs(), 'fontdata' => $this->fontData()];
    }

    /** @return list<string> */
    private function fontDirs(): array
    {
        return [
            ...(new ConfigVariables)->getDefaults()['fontDir'],
            storage_path('fonts'),
        ];
    }

    /** @return array<string, mixed> */
    private function fontData(): array
    {
        return (new FontVariables)->getDefaults()['fontdata'] + [
            'hindsiliguri' => [
                'R' => 'HindSiliguri-Regular.ttf',
                'B' => 'HindSiliguri-Bold.ttf',
                // useOTL ছাড়া বাংলা যুক্তাক্ষর ভেঙে যায় — Phase 0-এর
                // পরীক্ষায় ঠিক এটাই যাচাই করা হয়েছিল।
                'useOTL' => 0xFF,
                'useKashida' => 75,
            ],

            /* ⭐ নকশার "INVOICE" শিরোনাম — মালিকের বাছাই, ৩০ সেপ্টেম্বর ২০২৬: Playfair Display Black (OFL) */
            'playfair' => [
                'R' => 'PlayfairDisplay-Black.ttf',
                'B' => 'PlayfairDisplay-Black.ttf',
            ],
        ];
    }

    /**
     * ⭐ বিলের লোগো — মালিক, ৩০ সেপ্টেম্বর ২০২৬: *"INVOICE LOGO ALADA UPLOAD MUST"*, শাখা ধরে আলাদা।
     *
     * ⓘ ক্রম: কাগজের শাখার বিলের লোগো → কোম্পানির বিলের লোগো → প্রোফাইলের লোগো ([[BranchSettings::invoiceLogoPath()]])।
     * ⚠️ একটা **কপি**-তে বসে, সংরক্ষণ হয় না — প্রোফাইলের লোগো ডাটাবেসে যেমন আছে তেমন থাকে। ছাঁচগুলো আগের মতোই
     * `$company->logoData()` ডাকে, তাই কোনো নকশা ছুঁতে হয়নি। ফাইলটা না থাকলে প্রোফাইলেরটাই।
     */
    private function withInvoiceLogo(Company $company): Company
    {
        $path = app(BranchSettings::class)->invoiceLogoPath();

        if ($path === null || ! Storage::disk('public')->exists($path)) {
            return $company;
        }

        return (clone $company)->forceFill(['logo_path' => $path]);
    }

    private function currentCompany(): Company
    {
        $id = CompanyContext::id();

        if ($id === null) {
            throw new RuntimeException('Cannot print without a company in context.');
        }

        return Company::query()->findOrFail($id);
    }

    /**
     * ⓘ বড় কাগজের জায়গা — ১,২০০টা লেবেলের মতো লম্বা HTML-এ mPDF-এর রেগেক্স PHP-র ১০ লাখের সীমায় থামত, পাতা ৫০০
     *   (মালিক, ২০ ডিসেম্বর ২০২৬, লেবেল)। কেবল উপরে তোলা — নামানো হয় না।
     */
    private static function roomForBigPapers(): void
    {
        if ((int) ini_get('pcre.backtrack_limit') < 20000000) {
            ini_set('pcre.backtrack_limit', '20000000');
        }
    }
}
