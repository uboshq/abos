<?php

declare(strict_types=1);

namespace App\Core\Support;

use InvalidArgumentException;

/**
 * Code 128 — দাগগুলো নিজেরাই আঁকা, কোনো লাইব্রেরি ছাড়াই।
 *
 * ── কেন নিজে লেখা, প্যাকেজ নয় ───────────────────────────────────────
 * বারকোড আঁকার প্যাকেজ অনেক আছে, আর আজই এই রিপোতে দেখা গেল একটা
 * অব্যবহৃত নির্ভরতা (phpspreadsheet) কীভাবে গোটা সার্ভারে
 * `composer install` আটকে দিয়েছিল। Code 128-এর ছকটা একশো সারির একটা
 * টেবিল আর একটা যোগফল — যতটুকু লাগে ততটুকুই এখানে, আর ওটা কোনোদিন
 * PHP সংস্করণের সাথে ঝগড়া করবে না।
 *
 * ── কেন Code 128, EAN-13 নয় ─────────────────────────────────────────
 * EAN-13 খুচরা পণ্যের বিশ্বজোড়া নম্বর — ওটা কেনা হয়, বানানো যায় না।
 * ডিপো নিজের পণ্যের নিজের কোড দেয় (`PRD-0004`), আর তাতে অক্ষর ও
 * ড্যাশ থাকে। Code 128-B ঠিক ওটাই বইতে পারে, আর যেকোনো স্ক্যানার
 * সেটা পড়ে।
 *
 * ── কেন দাগগুলো div, SVG নয় ─────────────────────────────────────────
 * কাগজটা mPDF ছাপে। SVG-র সমর্থন ওখানে আংশিক, আর ভাঙলে লেবেলে
 * নীরবে একটা ফাঁকা ঘর ছাপা হত — যা স্ক্যানারের কাছে "পণ্য নেই"।
 * নিরেট রঙের সরু ঘর প্রতিটা রেন্ডারারেই একইভাবে ছাপে।
 */
final class Barcode
{
    /**
     * Code 128-এর ১০৭টা ছক — প্রতিটা ছয়টা সংখ্যার (দাগ, ফাঁক, দাগ…)।
     *
     * তালিকাটা স্পেকের, আবিষ্কারের নয়। শেষ তিনটা (স্টার্ট A/B/C) আর
     * থামার ছকটা আলাদা করে নিচে ব্যবহার হয়।
     *
     * @var list<string>
     */
    private const PATTERNS = [
        '212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312',
        '132212', '221213', '221312', '231212', '112232', '122132', '122231', '113222',
        '123122', '123221', '223211', '221132', '221231', '213212', '223112', '312131',
        '311222', '321122', '321221', '312212', '322112', '322211', '212123', '212321',
        '232121', '111323', '131123', '131321', '112313', '132113', '132311', '211313',
        '231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121',
        '313121', '211331', '231131', '213113', '213311', '213131', '311123', '311321',
        '331121', '312113', '312311', '332111', '314111', '221411', '431111', '111224',
        '111422', '121124', '121421', '141122', '141221', '112214', '112412', '122114',
        '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111',
        '111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112',
        '421211', '212141', '214121', '412121', '111143', '111341',
        '131141', '114113', '114311', '411113', '411311', '113141', '114131', '311141',
        '411131', '211412', '211214', '211232', '233111',
    ];

    /** স্টার্ট-B — অক্ষর, সংখ্যা ও চিহ্ন সবই বইতে পারে। */
    private const START_B = 104;

    /** স্টার্ট-C — দুই অঙ্ক এক ছকে (০০–৯৯); সংখ্যার কোড অর্ধেক চওড়া */
    private const START_C = 105;

    /** চলতি ছক বদল: C থেকে B-তে, B থেকে C-তে */
    private const CODE_B = 100;

    private const CODE_C = 99;

    private const STOP = 106;

    /**
     * ⭐ ২০৩ dpi থার্মাল প্রিন্টারের এক ডট, মিমিতে (25.4 / 203)। সবচেয়ে সরু দাগ (X) ডটের পূর্ণ গুণিতক না হলে কোনো দাগ ১ ডট, কোনোটা
     *   ২ ডট ছাপে — চওড়ার অনুপাত ভাঙে, স্ক্যানার পড়ে না (MRG, ২০ ডিসেম্বর ২০২৬: ৩৮×২৫-এ ১৩ অঙ্কের কোড X = ০.১৮৪mm = ১.৪৭ ডট)।
     */
    public const DOT = 0.125;

    /** নিচে নামার আগে সবচেয়ে সরু দাগ — ২ ডট; এর কমে ছাপা দাগ ছড়িয়ে যায় */
    public const MIN_X = 0.25;

    /** EAN-13/EAN-8-এর নিয়মের ফাঁকা অংশ (GS1): বাঁয়ে ১১ X, ডানে ৭ X (EAN-8: ৭ আর ৭) — mPDF নিজেই রাখে */
    private const EAN_QUIET = [13 => [11, 7], 8 => [7, 7]];

    /** mPDF-এর Code 128-এর নামমাত্র X (মিমি) — `size` এর গুণক */
    private const NOMINAL_C128 = 0.381;

    /** EAN-এর অঙ্কের ছক (GS1 General Specifications 5.2.1.2): L (বিজোড় প্যারিটি), G (জোড়), R (ডানের, L-এর উল্টো) */
    private const EAN_L = ['0001101', '0011001', '0010011', '0111101', '0100011', '0110001', '0101111', '0111011', '0110111', '0001011'];

    private const EAN_G = ['0100111', '0110011', '0011011', '0100001', '0011101', '0111001', '0000101', '0010001', '0001001', '0010111'];

    private const EAN_R = ['1110010', '1100110', '1101100', '1000010', '1011100', '1001110', '1010000', '1000100', '1001000', '1110100'];

    /** EAN-13-এর প্রথম অঙ্ক বাঁয়ের ছয়টার প্যারিটিতে লুকানো থাকে — দাগে নিজে আঁকা হয় না */
    private const EAN13_PARITY = ['LLLLLL', 'LLGLGG', 'LLGGLG', 'LLGGGL', 'LGLLGG', 'LGGLLG', 'LGGGLL', 'LGLGLG', 'LGLGGL', 'LGGLGL'];

    /**
     * ⭐ কোন ধরনে আঁকা: দোকানের কেনা মালের নম্বর বৈধ EAN-13/EAN-8 হলে সেটাই (খুচরার বিশ্বজোড়া নিয়ম, সবচেয়ে কম চওড়া, প্রতিটা স্ক্যানার পড়ে);
     *   বাকি সব Code 128 — সংখ্যার অংশ জোড়ায় জোড়ায় (Code C)। ⓘ চেক-ডিজিট ভুল এমন ১৩ অঙ্ক EAN নয় — Code 128-এ হুবহু, যাতে স্ক্যানে
     *   পণ্যের নিজের নম্বরটাই আসে (EAN-এ আঁকলে mPDF চেক-ডিজিট বদলে দিত, স্ক্যানে অন্য নম্বর)।
     *
     * @return 'EAN13'|'EAN8'|'C128'
     */
    public static function kind(string $value): string
    {
        $value = trim($value);
        if (preg_match('/^\d{13}$/', $value) === 1 && self::eanCheckDigit(substr($value, 0, 12)) === (int) $value[12]) {
            return 'EAN13';
        }
        if (preg_match('/^\d{8}$/', $value) === 1 && self::eanCheckDigit(substr($value, 0, 7)) === (int) $value[7]) {
            return 'EAN8';
        }

        return 'C128';
    }

    /** GS1-এর চেক-ডিজিট (EAN-8/EAN-13/UPC): ডান থেকে পালা করে ৩ আর ১ দিয়ে গুণ, যোগফল ১০-এর গুণিতকে তুলতে যা লাগে */
    public static function eanCheckDigit(string $digits): int
    {
        if (preg_match('/^\d+$/', $digits) !== 1) {
            throw new InvalidArgumentException('A check digit needs digits only.');
        }
        $sum = 0;
        foreach (array_reverse(str_split($digits)) as $i => $d) {
            $sum += (int) $d * ($i % 2 === 0 ? 3 : 1);
        }

        return (10 - $sum % 10) % 10;
    }

    /**
     * ⭐ Code 128-এর ছকের মান (স্টার্ট থেকে, চেক আর থামা ছাড়া) — যত কম ছক তত চওড়া দাগ:
     *   পুরোটা সংখ্যা হলে Code C (বিজোড় হলে শেষ অঙ্কটা Code B-তে বদলে); অক্ষর থাকলে Code B, তবে ভেতরে লম্বা সংখ্যার সারি (শুরুতে বা
     *   শেষে ৪+, মাঝে ৬+) Code C-তে — ISO/IEC 15417-এর পরিশিষ্টের সর্বনিম্ন-চওড়ার নিয়ম।
     *
     * @return list<int>
     */
    public static function symbols(string $value): array
    {
        $value = trim($value);
        if ($value === '') {
            throw new InvalidArgumentException('A barcode needs something to encode.');
        }
        foreach (str_split($value) as $character) {
            $point = ord($character);
            /*
             * Code 128-B ৩২ থেকে ১২৬ পর্যন্ত ASCII বইতে পারে।
             *
             * এর বাইরের অক্ষর — বাংলা নাম, বাংলা অঙ্ক, ট্যাব — নীরবে বাদ দিলে স্ক্যান করে অন্য একটা পণ্য বেরোত। তাই থামানো হয়,
             * আর ডাকা জায়গায় কোডটাই পাঠানো হয়, নাম নয়।
             */
            if ($point < 32 || $point > 126) {
                throw new InvalidArgumentException(
                    "Code 128-B cannot carry the character '{$character}'. Encode the product code, not its name."
                );
            }
        }

        $len = strlen($value);
        $out = [];
        $set = null;
        $i = 0;
        while ($i < $len) {
            $run = strspn($value, '0123456789', $i);
            $atStart = $i === 0;
            $atEnd = $i + $run === $len;
            $worthC = $atStart && $atEnd ? $run >= 2 : $run >= ($atStart || $atEnd ? 4 : 6);
            if (! $worthC) {
                $out = [...$out, ...self::inB($set, $value[$i])];
                $set = 'B';
                $i++;

                continue;
            }
            // ⓘ বিজোড় সারি: শুরুতে হলে শেষ অঙ্কটা পরের পালায় B-তে যায়; মাঝে বা শেষে হলে প্রথম অঙ্কটা B-তে আগে
            if ($run % 2 === 1 && ! $atStart) {
                $out = [...$out, ...self::inB($set, $value[$i])];
                $set = 'B';
                $i++;
                $run--;
            }
            $out[] = match ($set) {
                null => self::START_C,
                'B' => self::CODE_C,
            };
            $set = 'C';
            for ($k = 0, $pairs = intdiv($run, 2); $k < $pairs; $k++, $i += 2) {
                $out[] = (int) substr($value, $i, 2);
            }
        }

        return $out;
    }

    /** @return list<int> একটা অক্ষর Code B-তে — দরকার হলে আগে স্টার্ট-B বা B-তে বদল */
    private static function inB(?string $set, string $character): array
    {
        $head = match ($set) {
            null => [self::START_B],
            'C' => [self::CODE_B],
            default => [],
        };

        return [...$head, ord($character) - 32];
    }

    /**
     * একটা লেখা থেকে দাগের চওড়াগুলো।
     *
     * ফেরত আসে ১–৪ একক চওড়ার একটা তালিকা, আর প্রথমটা সবসময় কালো দাগ,
     * তারপর একটা করে বদলে বদলে।
     *
     * @return list<int>
     */
    public static function bars(string $value): array
    {
        $codes = self::symbols($value);
        $sum = $codes[0];
        foreach (array_slice($codes, 1) as $position => $code) {
            $sum += $code * ($position + 1);
        }

        // চেক ডিজিট — ১০৩ দিয়ে ভাগশেষ; ছাড়া কোনো স্ক্যানার পড়বে না
        $codes[] = $sum % 103;
        $codes[] = self::STOP;

        $bars = [];

        foreach ($codes as $code) {
            foreach (str_split(self::PATTERNS[$code]) as $width) {
                $bars[] = (int) $width;
            }
        }

        // থামার ছকের শেষে দুই এককের একটা বাড়তি দাগ — স্পেকের অংশ
        $bars[] = 2;

        return $bars;
    }

    /**
     * ছাপার জন্য HTML — নিরেট ঘরের সারি।
     *
     * @param  float  $unit  এক এককের চওড়া, মিলিমিটারে
     * @param  float  $height  দাগের উচ্চতা, মিলিমিটারে
     */
    public static function html(string $value, float $unit = 0.33, float $height = 12): string
    {
        $html = '';
        $black = true;

        foreach (self::bars($value) as $width) {
            $mm = round($width * $unit, 3);

            $html .= '<span style="display:inline-block;width:'.$mm.'mm;height:'.$height.'mm;'
                .'background:'.($black ? '#000' : '#fff').';vertical-align:top;"></span>';

            $black = ! $black;
        }

        return $html;
    }

    /**
     * ⭐ PDF-এর জন্য — mPDF-এর নিজের `<barcode>` ট্যাগ (১৩ ডিসেম্বর ২০২৬)।
     *
     * ⛔ [[html()]]-এর inline-block ঘর mPDF আঁকে না: লেবেলের PDF-এ নাম আর নম্বর উঠত, দাগ একটাও না (ডেমোর ছাপা ছবি করে ধরা)।
     * ⭐ ধরন [[kind()]] দেখে: বৈধ EAN-13/EAN-8 → mPDF-এর EAN13/EAN8 (নিয়মের ফাঁকা অংশ, গার্ড, প্যারিটি mPDF-এর); বাকি সব Code 128 —
     *   ছক আমাদের নিজের ([[symbols()]], সংখ্যা জোড়ায়), mPDF-কে দেওয়া C128RAW হয়ে, চেক-ডিজিট mPDF বসায়।
     * ⭐ সবচেয়ে সরু দাগ ([[moduleWidth()]]) ২০৩ dpi-র পূর্ণ ডটে — ০.২৫mm (২ ডট), চাওয়া `$unit` বড় হলে তার নিচের পূর্ণ ডট; জায়গা না
     *   থাকলে তবেই সরু (MRG, ২০ ডিসেম্বর ২০২৬: ৩৮×২৫-এ ১৩ অঙ্ক C128B-তে ১.৪৭ ডট — স্ক্যানার পড়ত না)।
     * ⓘ Code 128-এর দুই পাশের ফাঁকা অংশ ৪ X — স্টিকারে ১০ X-এর জায়গা নেই, আর স্ক্যানার ৪ X-এ পড়ে।
     */
    public static function pdf(string $value, float $maxWidth, float $height = 12, float $unit = 0.33): string
    {
        $value = trim($value);
        $kind = self::kind($value);

        if ($kind !== 'C128') {
            // ⓘ mPDF-এর নিজের EAN দাগের নিচে OCR-B অঙ্ক ছাপে (বন্ধ করার উপায় নেই) — দাগ খাটো হত আর নম্বর দুবার; তাই দাগ নিজেরা,
            //   কেবল কালো আয়তক্ষেত্রের SVG (mPDF ভেক্টরে আঁকে), নম্বর নিচে লেবেলের নিজের সারিতে (মালিকের OK নকশা)
            $modules = self::eanModules($value);
            [$left, $right] = self::EAN_QUIET[strlen($value)];
            $x = self::moduleWidth($unit, $maxWidth, strlen($modules) + $left + $right);

            return self::svg($modules, $x, $height, $left, $right);
        }

        $x = self::moduleWidth($unit, $maxWidth, array_sum(self::bars($value)) + 8);
        $size = $x / self::NOMINAL_C128;

        return '<barcode code="'.implode(' ', self::symbols($value)).'" type="C128RAW" size="'.self::down($size).'" height="'
            .round($height / (10 * $size), 4).'" quiet_zone_left="4" quiet_zone_right="4" />';
    }

    /**
     * সবচেয়ে সরু দাগের চওড়া (মিমি): চাওয়া মাপের নিচের পূর্ণ ডট (অন্তত ২ ডট); গোটা কোড `$maxWidth`-এ না আঁটলে আঁটে এমন সবচেয়ে বড়
     * পূর্ণ ডট; তাও না হলে (১৫×১০-এর মতো ছোট স্টিকার) যতটুকু ধরে — ডটে মেলে না, তবু স্টিকার ছাড়ায় না।
     */
    public static function moduleWidth(float $unit, float $maxWidth, int $modules): float
    {
        $wanted = max(self::MIN_X, floor($unit / self::DOT + 1e-9) * self::DOT);
        $fits = $maxWidth / $modules;
        if ($fits >= $wanted) {
            return $wanted;
        }
        $dots = floor($fits / self::DOT + 1e-9) * self::DOT;

        if ($dots >= self::MIN_X) {
            return $dots;
        }

        // ⭐ ২ ডটে না ধরলে ১ ডট — ভগ্নাংশ নয় (MRG, ২০ ডিসেম্বর ২০২৬: ৩৮×২৫-এ ১২ অক্ষরের সিরিয়াল ০.১৯৫mm = ১.৫৬ ডট — দাগ কোনোটা ১, কোনোটা ২
        //   ডট ছাপত, ২০৩ dpi-তে পড়া যেত না; পূর্ণ ১ ডটে প্রতিটা দাগ ঠিক মাপে)। এর চেয়েও ছোট (১৫×১০) হলে যতটুকু ধরে
        return $fits >= self::DOT ? self::DOT : floor($fits * 10000) / 10000;
    }

    /**
     * EAN-13/EAN-8-এর ৯৫/৬৭টা ঘর ('1' কালো, '0' সাদা): শুরুর গার্ড 101, বাঁয়ের অঙ্ক (EAN-13-এ প্রথম অঙ্ক ধরে L/G প্যারিটি; EAN-8-এ
     * সব L), মাঝের গার্ড 01010, ডানের অঙ্ক R, শেষের গার্ড 101।
     */
    public static function eanModules(string $value): string
    {
        $kind = self::kind($value);
        if ($kind === 'C128') {
            throw new InvalidArgumentException("'{$value}' is not a valid EAN-13 or EAN-8 (length or check digit).");
        }
        $d = array_map('intval', str_split(trim($value)));
        if ($kind === 'EAN13') {
            $parity = self::EAN13_PARITY[$d[0]];
            $left = '';
            for ($k = 0; $k < 6; $k++) {
                $left .= ($parity[$k] === 'L' ? self::EAN_L : self::EAN_G)[$d[$k + 1]];
            }
            $right = implode('', array_map(fn (int $n): string => self::EAN_R[$n], array_slice($d, 7)));
        } else {
            $left = implode('', array_map(fn (int $n): string => self::EAN_L[$n], array_slice($d, 0, 4)));
            $right = implode('', array_map(fn (int $n): string => self::EAN_R[$n], array_slice($d, 4)));
        }

        return '101'.$left.'01010'.$right.'101';
    }

    /** কালো ঘরগুলো মিলিয়ে আয়তক্ষেত্র — SVG (মিমি), দুই পাশে ফাঁকা অংশসহ; mPDF data-URI ছবি হিসেবে ভেক্টরে আঁকে */
    private static function svg(string $modules, float $x, float $height, int $quietLeft, int $quietRight): string
    {
        $width = round((strlen($modules) + $quietLeft + $quietRight) * $x, 4);
        $rects = '';
        preg_match_all('/1+/', $modules, $runs, PREG_OFFSET_CAPTURE);
        foreach ($runs[0] as [$run, $at]) {
            $rects .= '<rect x="'.round(($quietLeft + $at) * $x, 4).'" y="0" width="'.round(strlen($run) * $x, 4).'" height="'.$height.'"/>';
        }
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="'.$width.'mm" height="'.$height.'mm" viewBox="0 0 '.$width.' '.$height.'"'
            .' shape-rendering="crispEdges"><g fill="#000">'.$rects.'</g></svg>';

        return '<img src="data:image/svg+xml;base64,'.base64_encode($svg).'" alt="" style="width:'.$width.'mm;height:'.$height.'mm" />';
    }

    /**
     * ⭐ লেবেলের QR (মালিক, ২০ ডিসেম্বর ২০২৬, সব কোম্পানির) — ভেতরে কেবল নম্বর (পণ্যের বারকোড/কোড, বা পিসের IMEI/সিরিয়াল), কোনো
     * লিংক নয়; তাই কাউন্টারের স্ক্যানার বারকোডের পথেই পণ্য বা পিস তোলে। ঘরে বানানো [[QrCode]] (EC স্তর M — বিলের QR-এর একই;
     * mPDF-এর `<barcode type="QR">` লাইভে চলে না, mpdf/qrcode vendor-এ নেই), চার ঘরের ফাঁকা কিনারা।
     * ⭐ প্রতিটা ঘর ২০৩ dpi-র পূর্ণ ডটে — `$maxSide` মিমির বর্গে যত বড় পূর্ণ ডট ধরে (দাগের একই নিয়ম, [[moduleWidth()]])।
     */
    public static function qr(string $value, float $maxSide, int $quiet = 4): string
    {
        $value = trim($value);
        self::symbols($value); // ⓘ দাগের একই পাহারা — ASCII-র বাইরের হরফ (বাংলা অঙ্ক) থামায়, নীরবে বদলায় না
        $quiet = max(1, min(4, $quiet));
        $modules = count(QrCode::matrix($value)) + 2 * $quiet;
        $fit = $maxSide / $modules;
        $x = floor($fit / self::DOT + 1e-9) * self::DOT;
        if ($x < self::DOT) {
            $x = floor($fit * 10000) / 10000;
        }
        $side = round($modules * $x, 4);

        return '<img src="data:image/svg+xml;base64,'.base64_encode(QrCode::svg($value, scale: 1, quiet: $quiet)).'" alt=""'
            .' style="width:'.$side.'mm;height:'.$side.'mm" />';
    }

    /** ⓘ নিচের দিকে কাটা — উপরে তুললে দাগ স্টিকারের কিনার ছাড়াত (১৫mm-এ ১৩.৫১ মিমি) */
    private static function down(float $size): float
    {
        return floor($size * 10000) / 10000;
    }
}
