<?php

declare(strict_types=1);

namespace Tests\Feature\Architecture;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * ⛔ হাতে থাকা কাগজকে তালা দিয়ে আবার পড়া হয় সব শাখা জুড়ে — দেখার শাখার দেয়াল ছাড়া, কোম্পানির দেয়াল রেখে (fe, ১৩ অক্টোবর ২০২৬)।
 *
 * ── কী ভেঙেছিল ──────────────────────────────────────────────────────
 * শাখার দেয়ালওয়ালা মডেল ([[ScopedToUserBranch]]) পড়ে যিনি দেখছেন তাঁর বাছা শাখা দিয়ে। শেষ-সইয়ের শ্রোতা বা অন্য শাখার কাগজে কাজ
 * করা সেবা কাগজটা হাতে পেয়েও `Model::query()->whereKey($x->id)->lockForUpdate()` দিয়ে আবার পড়ত — সইকারী অন্য শাখা দেখালে
 * "No query results", কাজ মাঝপথে থামত (ঋণের তোলা, ডিলারের DO; [[ALoanMovesMoneyOnlyOnceSignedTest]],
 * [[ADealerWritesTheDeliveryOrderAndTheSupervisorSignsItTest]])।
 *
 * ── নিয়ম ────────────────────────────────────────────────────────────
 * তালার বাক্যে শাখার দেয়ালের মডেল, আর চাবি হাতে থাকা মডেলের (`$x->id`, `$x->getKey()`, `$x->foo_id`) → `acrossBranches()` বা
 * `withoutGlobalScope(...)` লাগবে। ⓘ কাগজটা আগেই দেয়াল পেরিয়ে হাতে এসেছে, তাই আবার-পড়া কারও নাগাল বাড়ায় না।
 * ⛔ ফর্ম থেকে আসা আইডির তালিকা (আদায়ের বিল, প্রস্তাবের বিল) এই নিয়মের বাইরে — সেখানে দেয়ালটাই নিরাপত্তা; পাহারা সেগুলো ধরে না,
 * কারণ চাবি `$x->...` নয়।
 */
final class ARowInHandIsLockedAcrossBranchesTest extends TestCase
{
    /**
     * ইচ্ছা করে ছাড় — ফাইল → [সংখ্যা, কারণ]। প্রতিটা সারি একটা সিদ্ধান্ত, কারণ পাশে।
     *
     * @var array<string, array{int, string}>
     */
    private const EXCUSED = [
        'app/Modules/Restaurant/Services/ProductionService.php' => [1, 'রেস্টুরেন্ট পরে — মালিক, fe মারফত ১৩ অক্টোবর ২০২৬: ২১ অক্টোবরের পরে'],
    ];

    public function test_every_locked_re_read_of_a_row_in_hand_looks_across_branches(): void
    {
        $scoped = $this->scopedModels();
        $this->assertGreaterThan(30, count($scoped), 'দাবির ভিত্তি: শাখার দেয়ালওয়ালা মডেল পাওয়া গেল না।');

        $found = [];

        foreach (File::allFiles(app_path()) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $count = $this->scopedReReadsIn($file->getContents(), $scoped);

            if ($count > 0) {
                $found['app/'.str_replace('\\', '/', $file->getRelativePathname())] = $count;
            }
        }

        foreach (self::EXCUSED as $path => [$count, $why]) {
            $this->assertNotSame('', $why);
            $this->assertSame($count, $found[$path] ?? 0, "ছাড়ের তালিকা পুরনো: {$path} — সারানো হলে ছাড়টা তুলুন।");
            unset($found[$path]);
        }

        // ⓘ ৩৫টা জায়গা ১৩ অক্টোবর ২০২৬-এ সেবা ধরে ধরে সারানো (প্রতিটার নিজের কমিট); এখন কোথাও নেই
        ksort($found);

        $this->assertSame([], $found,
            '⛔ হাতে থাকা কাগজের তালা-দেওয়া আবার-পড়া শাখার দেয়াল দিয়ে — `acrossBranches()` লাগবে।');
    }

    public function test_the_guard_sees_the_shape_it_hunts(): void
    {
        $scoped = ['App\Modules\Finance\Models\Loan' => true];
        // ⓘ আসল ফাইলের মতো — namespace আর use নিজের লাইনে
        $head = "<?php\nnamespace App\\Modules\\Finance\\Services;\nuse App\\Modules\\Finance\\Models\\Loan;\n";

        $this->assertSame(1, $this->scopedReReadsIn($head.'$loan = Loan::query()->whereKey($movement->loan_id)->lockForUpdate()->firstOrFail();', $scoped));
        $this->assertSame(0, $this->scopedReReadsIn($head.'$loan = Loan::acrossBranches()->whereKey($movement->loan_id)->lockForUpdate()->firstOrFail();', $scoped));
        // ⓘ ফর্ম থেকে আসা আইডি — নিয়মের বাইরে
        $this->assertSame(0, $this->scopedReReadsIn($head.'$rows = Loan::query()->whereKey($ids)->lockForUpdate()->get();', $scoped));
        $this->assertSame(1, $this->scopedReReadsIn($head.'$l = Loan::query()->lockForUpdate()->findOrFail($loan->getKey());', $scoped));

        // ⭐ পুরো নাম ধরে (ba1, 20 Dec 2026): একই ছোট নামের দেয়ালহীন মডেল ধরা নয়; পুরো নামে, নিজের namespace-এ বা `as` দিয়ে লেখা দেয়ালের মডেল ধরা
        $this->assertSame(0, $this->scopedReReadsIn("<?php\nnamespace App\\Modules\\Commerce\\Services;\nuse App\\Modules\\Commerce\\Models\\Loan;\n"
            .'$l = Loan::query()->lockForUpdate()->findOrFail($loan->id);', $scoped), 'দেয়ালহীন একই নামের মডেল ধরা পড়ল');
        $this->assertSame(1, $this->scopedReReadsIn("<?php\nnamespace App\\Modules\\Commerce\\Services;\n"
            .'$l = \App\Modules\Finance\Models\Loan::query()->lockForUpdate()->findOrFail($loan->id);', $scoped), 'পুরো নামে লেখা ধরা পড়েনি');
        $this->assertSame(1, $this->scopedReReadsIn("<?php\nnamespace App\\Modules\\Finance\\Models;\n"
            .'$l = Loan::query()->lockForUpdate()->findOrFail($loan->id);', $scoped), 'নিজের namespace-এর মডেল ধরা পড়েনি');
        $this->assertSame(1, $this->scopedReReadsIn("<?php\nnamespace X;\nuse App\\Modules\\Finance\\Models\\Loan as Debt;\n"
            .'$l = Debt::query()->lockForUpdate()->findOrFail($loan->id);', $scoped), '`as` দিয়ে আনা ধরা পড়েনি');
        $this->assertSame(1, $this->scopedReReadsIn("<?php\nnamespace X;\nuse App\\Modules\\Finance\\Models;\n"
            .'$l = Models\Loan::query()->lockForUpdate()->findOrFail($loan->id);', $scoped), 'আংশিক নামে লেখা ধরা পড়েনি');
    }

    /**
     * ⭐ পুরো ক্লাস-নাম ধরে (ba1, abos-64, 20 Dec 2026) — আগে ছোট নাম ধরত, তাই দেয়ালহীন কমার্সের Shipment বা সার্ভিসের Booking
     *    Sales বা CRM-এর একই নামের দেয়ালের মডেল বলে ধরা পড়ত (আর acrossBranches() ওদের নেই)।
     *
     * @return array<string, true>
     */
    private function scopedModels(): array
    {
        $names = [];

        foreach (File::allFiles(app_path()) as $file) {
            $source = $file->getContents();

            if ($file->getExtension() === 'php' && preg_match('/^\s*use ScopedToUserBranch;/m', $source)
                && preg_match('/^namespace\s+([A-Za-z0-9_\\\\]+)\s*;/m', $source, $ns)) {
                $names[$ns[1].'\\'.$file->getFilenameWithoutExtension()] = true;
            }
        }

        return $names;
    }

    /** ⓘ লেখা নামটা পুরো নামে — `\A\B` হুবহু; নইলে ফাইলের `use` (বা `as`) প্রথম টুকরোর সাথে মিলিয়ে; নইলে ফাইলের নিজের namespace */
    private function resolve(string $written, string $source): string
    {
        if (str_starts_with($written, '\\')) {
            return ltrim($written, '\\');
        }

        $first = explode('\\', $written)[0];
        preg_match_all('/^use\s+([A-Za-z0-9_\\\\]+)(?:\s+as\s+([A-Za-z0-9_]+))?\s*;/m', $source, $uses, PREG_SET_ORDER);

        foreach ($uses as $use) {
            $alias = ($use[2] ?? '') !== '' ? $use[2] : substr((string) strrchr('\\'.$use[1], '\\'), 1);

            if ($alias === $first) {
                return $use[1].substr($written, strlen($first));
            }
        }

        return preg_match('/^namespace\s+([A-Za-z0-9_\\\\]+)\s*;/m', $source, $ns) === 1 ? $ns[1].'\\'.$written : $written;
    }

    /** @param  array<string, true>  $scoped */
    private function scopedReReadsIn(string $source, array $scoped): int
    {
        $count = 0;
        $offset = 0;

        while (($at = strpos($source, 'lockForUpdate()', $offset)) !== false) {
            $offset = $at + 1;
            $start = max((int) strrpos(substr($source, 0, $at), ';'), (int) strrpos(substr($source, 0, $at), '{'), (int) strrpos(substr($source, 0, $at), '}'));
            $end = strpos($source, ';', $at);
            $statement = (string) preg_replace('~/\*.*?\*/|//[^\n]*~s', '', substr($source, $start, ($end === false ? strlen($source) : $end) - $start));

            if (! preg_match('/(\\\\?[A-Z][A-Za-z0-9_\\\\]*)::query\(\)/', $statement, $m) || ! isset($scoped[$this->resolve($m[1], $source)])) {
                continue;
            }

            if (str_contains($statement, 'withoutGlobalScope') || str_contains($statement, 'acrossBranches')) {
                continue;
            }

            if (preg_match('/(whereKey|find|findOrFail)\(\s*\$[a-zA-Z_]+->(id|getKey\(\)|[a-z_]+_id)\s*\)/', $statement)) {
                $count++;
            }
        }

        return $count;
    }
}
