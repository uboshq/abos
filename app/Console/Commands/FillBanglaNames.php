<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Support\CompanyContext;
use App\Modules\Inventory\Models\Product;
use Illuminate\Console\Command;

/**
 * ⭐ পণ্যের বাংলা নাম CSV থেকে বসানো — কেবল যেখানে আজ খালি (মালিক, ২০ ডিসেম্বর ২০২৬: আদি কর্পোরেশনের পণ্যের বাংলা নাম)।
 *
 * ── নিয়ম ─────────────────────────────────────────────────────────────
 * ⛔ কখনো ওপরে লেখে না: বাংলা নাম আগে থেকে থাকলে সারিটা বাদ। ⛔ CSV-র ইংরেজি নাম আজকের নামের সঙ্গে না মিললে বাদ —
 *   তালিকা বানানোর পরে কেউ পণ্যটা বদলে থাকলে ভুল নাম বসে না। ⓘ ডিফল্টে কেবল গোনে আর দেখায়; `--apply` দিলে তবেই লেখে।
 * ⓘ লেখা হয় মডেল দিয়ে (`IsAudited`), পণ্যের নিজের কোম্পানির প্রসঙ্গে — প্রতিটা বদলের নিরীক্ষা-সারি সেই কোম্পানির খাতায়।
 *
 * CSV: UTF-8 (BOM থাকলেও চলে), মাথার সারিতে অন্তত `id` আর `name_bn_new`; `name_en` থাকলে মিলিয়ে দেখা হয়।
 */
class FillBanglaNames extends Command
{
    protected $signature = 'abos:fill-bangla-names
        {csv : তালিকার ফাইল — id, name_en, name_bn_new}
        {--apply : সত্যিই লেখা — না দিলে কেবল গোনে}';

    protected $description = 'পণ্যের খালি বাংলা নাম CSV থেকে বসায় — কখনো ওপরে লেখে না; ডিফল্টে কেবল গোনে';

    public function handle(): int
    {
        $path = (string) $this->argument('csv');
        $handle = is_file($path) ? fopen($path, 'r') : false;
        if ($handle === false) {
            $this->error('ফাইল খোলা গেল না: '.$path);

            return self::FAILURE;
        }

        $head = fgetcsv($handle, null, ',', '"', '');
        $head = array_map(fn ($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h) ?? '')), $head === false ? [] : $head);
        $col = array_flip($head);
        if (! isset($col['id'], $col['name_bn_new'])) {
            fclose($handle);
            $this->error('মাথার সারিতে id আর name_bn_new লাগবে।');

            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        $count = ['fill' => 0, 'has_name' => 0, 'missing' => 0, 'name_changed' => 0, 'blank' => 0];

        while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
            $id = (int) ($row[$col['id']] ?? 0);
            $bn = trim((string) ($row[$col['name_bn_new']] ?? ''));
            if ($id <= 0 || $bn === '') {
                $count['blank']++;

                continue;
            }

            $product = Product::query()->withoutGlobalScopes()->find($id);
            if ($product === null) {
                $count['missing']++;

                continue;
            }
            if (trim((string) $product->name_bn) !== '') {
                $count['has_name']++;

                continue;
            }
            if (isset($col['name_en']) && $this->squash((string) ($row[$col['name_en']] ?? '')) !== $this->squash((string) $product->name_en)) {
                $count['name_changed']++;
                $this->line("বাদ (ইংরেজি নাম বদলেছে): #{$id} {$product->name_en}");

                continue;
            }

            $count['fill']++;
            if ($apply) {
                CompanyContext::forCompany((int) $product->company_id, function () use ($product, $bn): void {
                    $product->forceFill(['name_bn' => mb_substr($bn, 0, 191)])->save();
                });
            }
        }
        fclose($handle);

        $this->line(($apply ? 'বসানো হলো' : 'বসবে').": {$count['fill']}");
        $this->line("বাদ — বাংলা নাম আগে থেকেই আছে: {$count['has_name']} · পণ্য নেই: {$count['missing']} · ইংরেজি নাম বদলেছে: {$count['name_changed']} · খালি সারি: {$count['blank']}");
        if (! $apply && $count['fill'] > 0) {
            $this->line('লিখতে হলে --apply দিয়ে আবার চালান।');
        }

        return self::SUCCESS;
    }

    /** ⓘ মেলানোর জন্য — বাড়তি ফাঁকা এক করা, ছোট হাতের */
    private function squash(string $name): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $name)));
    }
}
