<?php

declare(strict_types=1);

namespace Tests\Feature\Architecture;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * ⭐ ঠিকানা বা ফর্মের একটা ঘর পড়া হয় তার আকারে — নইলে একটা বাঁকা লিংকেই পাতা ৫০০।
 *
 * ── ⛔ কী ঘটেছিল, ২৪ ডিসেম্বর ২০২৬ (অতিথির পাতার অডিট, fe/guest-audit) ──────────────
 * লগইন ছাড়া খোলা সাতটা পাতা একটা বাঁকা লিংকেই ৫০০ দিত:
 *   · `?q[]=x` — PHP ঘরটাকে অ্যারে বানায়, আর `(string)` অ্যারে = "Array to string" সতর্কতা, যা Laravel-এ ব্যতিক্রম;
 *     `trim()`-এর মতো ফাংশন অ্যারে পেলে TypeError; `'%'.$x.'%'` জোড়াও একই সতর্কতা; `$request->string()`-ও ভিতরে `(string)`।
 *   · `?day=2026-13-45` বা `?date=abc` — ছাঁচ মিলুক বা না মিলুক, Carbon না-পড়তে-পারা লেখায় ব্যতিক্রম ছোড়ে।
 * কর্মীদের পাতায় একই ধরন ছিল ~৭০০ জায়গায়। সব সারানো হলো এক পথে, আর এই পাহারা নতুনটা লেখার সময়েই ধরে।
 *
 * ── ⭐ পথ ([[\App\Core\Support\PhoneInput]]) ───────────────────────────────────────────
 *   · ঠিকানার ঘর লেখা হিসেবে: `PhoneInput::text($request, 'q')` — অ্যারে এলে default।
 *   · ফর্ম বা JSON-এর ঘর লেখা হিসেবে: `PhoneInput::posted($request, 'note')`; Stringable চাইলে `str(PhoneInput::posted(...))`।
 *   · সত্যিকারের দিন (YYYY-MM-DD): `PhoneInput::day($request->query('day'))` — নইলে null।
 *   · PHP যে সময় পড়তে পারে: `PhoneInput::moment($request->query('date'))` — নইলে null; তারপর `Carbon::parse()`।
 *   · `validate()`-এর ফেরত দেওয়া `$data['x']` নিরাপদ — নিয়মটাই আকার দেখে নিয়েছে।
 *
 * ⓘ `(int)`, `(float)`, `(bool)`, `(array)` এখানে নেই: অ্যারে থেকে সংখ্যা বা হ্যাঁ-না বানাতে PHP চুপ থাকে, ৫০০ দেয় না।
 * ⓘ কুকিও নেই: Laravel কুকি তালা দিয়ে রাখে, বানানো অ্যারে খুললে null।
 */
final class ARequestValueIsReadInItsShapeTest extends TestCase
{
    /** অনুরোধ ধরা হাত: `$request->`, `request()->` (FormRequest-এর ভিতরে `$this->` আলাদা যোগ হয়) */
    private const R = '(?:\$request|request\(\s*\))';

    /** খোলা-বন্ধ বন্ধনীর জোড়া (ভিতরের বন্ধনী আর উদ্ধৃতি-চিহ্নের লেখা সমেত) */
    private const ARGS = '(?<args>\((?:[^()\'"]++|\'(?:[^\'\\\\]|\\\\.)*+\'|"(?:[^"\\\\]|\\\\.)*+"|(?&args))*+\))';

    private const READ = '->(?:query|input|get|post)\(';

    /** তারিখ পড়ার ডাক — কেবল Carbon/Date-এর (নিজের `self::parse()` এখানে আসে না) */
    private const DATES = '(?:Carbon|CarbonImmutable|Date)::(?:parse|createFromFormat)';

    /** লেখার ফাংশন — প্রথম ঘরে অ্যারে পেলে TypeError, বা ভিতরে `(string)` */
    private const TEXT_FUNCTIONS = 'trim|ltrim|rtrim|strtolower|strtoupper|mb_strtolower|mb_strtoupper|strlen|mb_strlen|substr|mb_substr'
        .'|str_contains|str_starts_with|str_ends_with|ucfirst|ucwords|addcslashes|urlencode|rawurlencode|htmlspecialchars|e|strtotime|str|Str::\w+';

    /**
     * @return array<string, string> ধরনের নাম => ছাঁকনি; `{R}` জায়গায় অনুরোধ ধরা হাত বসে
     */
    private function sieves(): array
    {
        return [
            '(string) of a raw value' => '/\(string\)\s*{R}'.self::READ.'/',
            '(string) of request(\'x\')' => '/\(string\)\s*request\(\s*[\'"$]/',
            'a Stringable of a raw value' => '/{R}->(?:string|str)\(/',
            'a text function on a raw value' => '/(?<![\w>$:\\\\])(?:'.self::TEXT_FUNCTIONS.')\(\s*{R}'.self::READ.'/',
            'a raw value joined with .' => '/(?:\.=?\s*{R}'.self::READ.'|{R}->(?:query|input|get|post)'.self::ARGS.'\s*\.(?![.\d]))/',
            'a date read straight from the request' => '/(?:'.self::DATES.'|new\s+\\\\?DateTime(?:Immutable)?)\((?:[^;()]{0,40}?,\s*)?'
                .'(?:\(string\)\s*)?(?:{R}'.self::READ.'|PhoneInput::(?:text|posted)\()/',
        ];
    }

    public function test_no_request_value_is_read_out_of_its_shape(): void
    {
        $this->assertTheSievesCatch();

        $found = [];
        $files = 0;

        foreach ($this->files() as $path) {
            $files++;
            $code = $this->code($path);
            $r = $this->isAFormRequest($path, $code) ? '(?:\$request|request\(\s*\)|\$this)' : self::R;

            foreach ($this->sieves() as $kind => $sieve) {
                if (preg_match_all(str_replace('{R}', $r, $sieve), $code, $hits, PREG_OFFSET_CAPTURE) > 0) {
                    foreach ($hits[0] as [$text, $at]) {
                        $found[] = $this->where($path, $code, $at).'  '.$kind.': '.mb_substr(trim($text), 0, 90);
                    }
                }
            }

            foreach ($this->patternThenParse($code) as $line) {
                $found[] = $this->relative($path).':'.$line.'  a YYYY-MM-DD pattern, then a parse, with no real-day check';
            }
        }

        $this->assertGreaterThan(3000, $files, "কেবল {$files}টা ফাইল পড়া হয়েছে — খোঁজাই হয়নি।");

        sort($found);
        $this->assertSame([], $found, implode("\n", array_merge(
            ['এই জায়গাগুলো অনুরোধের একটা ঘর তার আকার না দেখেই পড়ে — `?x[]=1` বা `?date=abc` দিলেই পাতা ৫০০:', ''],
            $found,
            [
                '',
                'ঠিকানার ঘর: PhoneInput::text($request, \'x\'); ফর্মের ঘর: PhoneInput::posted($request, \'x\');',
                'দিন: PhoneInput::day(...); সময়: PhoneInput::moment(...) তারপর Carbon::parse; অথবা validate()-এর $data।',
            ],
        )));
    }

    /** ⭐ ছাঁকনি ধরতে পারে কিনা — "কিছু পাওয়া যায়নি" তখনই অর্থবহ */
    private function assertTheSievesCatch(): void
    {
        $bad = [
            '(string) of a raw value' => '$q = (string) $request->query(\'q\', \'\');',
            '(string) of request(\'x\')' => '$q = (string) request(\'q\');',
            'a Stringable of a raw value' => '$q = $request->string(\'q\')->trim();',
            'a text function on a raw value' => '$q = trim($request->query(\'q\'));',
            'a raw value joined with .' => '$like = \'%\'.$request->query(\'q\').\'%\';',
            'a date read straight from the request' => '$d = Carbon::parse((string) $request->query(\'date\'));',
        ];
        $good = [
            '$q = PhoneInput::text($request, \'q\');',
            '$n = (int) $request->query(\'page\', 1);',
            '$q = trim($data[\'q\'] ?? \'\');',
            '$d = ($v = PhoneInput::moment($request->query(\'date\'))) !== null ? Carbon::parse($v) : today();',
            '$on = $request->boolean(\'on\');',
            '$hidden = self::parse(PhoneInput::posted(request(), \'hide\'));',
        ];

        foreach ($bad as $kind => $sample) {
            $sieve = str_replace('{R}', self::R, $this->sieves()[$kind]);
            $this->assertSame(1, preg_match($sieve, $sample), "ছাঁকনি '{$kind}' নিজের নমুনাই ধরে না: {$sample}");
        }
        foreach ($good as $sample) {
            foreach ($this->sieves() as $kind => $sieve) {
                $this->assertSame(0, preg_match(str_replace('{R}', self::R, $sieve), $sample), "ছাঁকনি '{$kind}' ঠিক লেখাকে ভুল বলে: {$sample}");
            }
        }
        $this->assertSame([1], $this->patternThenParse("if (preg_match('/^\\d{4}-\\d{2}-\\d{2}\$/', \$raw) === 1) {\n    return Carbon::parse(\$raw);\n}"));
        $this->assertSame([], $this->patternThenParse("if (preg_match('/^\\d{4}-\\d{2}-\\d{2}\$/', \$raw) === 1 && strtotime(\$raw) !== false) {\n    return Carbon::parse(\$raw);\n}"));
    }

    /**
     * ছাঁচ মিলিয়েই পড়া: `\d{4}-\d{2}-\d{2}$` দেখে পরের দুই লাইনের মধ্যে `parse`/`DateTime`, অথচ সত্যিকারের দিন দেখা নেই
     * (`checkdate`, `strtotime`, `PhoneInput::day`/`moment`, বা `createFromFormat` — শেষটা ছুড়ে না, গড়িয়ে নেয়)।
     *
     * @return list<int> লাইন নম্বর
     */
    private function patternThenParse(string $code): array
    {
        $lines = explode("\n", $code);
        $out = [];
        foreach ($lines as $i => $line) {
            if (! str_contains($line, '\d{4}-\d{2}-\d{2}$')) {
                continue;
            }
            $window = implode("\n", array_slice($lines, $i, 3));
            if (preg_match('/'.self::DATES.'\(|new\s+\\\\?DateTime/', $window) === 1
                && preg_match('/checkdate|strtotime|PhoneInput::(?:day|moment)|createFromFormat/', $window) !== 1) {
                $out[] = $i + 1;
            }
        }

        return $out;
    }

    /** কোড, মন্তব্য বাদে (লাইন গোনা ঠিক রেখে) — মন্তব্যে ভুলটার বর্ণনা থাকে, ভুলটা নয় */
    private function code(string $path): string
    {
        $source = File::get($path);
        if (str_ends_with($path, '.blade.php')) {
            return (string) preg_replace_callback('/\{\{--.*?--\}\}/s', fn (array $m): string => str_repeat("\n", substr_count($m[0], "\n")), $source);
        }

        $out = '';
        foreach (token_get_all($source) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                $out .= str_repeat("\n", substr_count($token[1], "\n"));

                continue;
            }
            $out .= is_array($token) ? $token[1] : $token;
        }

        return $out;
    }

    private function isAFormRequest(string $path, string $code): bool
    {
        return str_contains(str_replace('\\', '/', $path), '/Requests/') || str_contains($code, 'extends FormRequest');
    }

    /** @return list<string> */
    private function files(): array
    {
        $out = [];
        foreach ([app_path(), resource_path('views')] as $root) {
            foreach (File::allFiles($root) as $file) {
                if (str_ends_with($file->getFilename(), '.php')) {
                    $out[] = $file->getPathname();
                }
            }
        }

        return $out;
    }

    private function where(string $path, string $code, int $at): string
    {
        return $this->relative($path).':'.(substr_count(substr($code, 0, $at), "\n") + 1);
    }

    private function relative(string $path): string
    {
        return str_replace([base_path().DIRECTORY_SEPARATOR, '\\'], ['', '/'], $path);
    }
}
