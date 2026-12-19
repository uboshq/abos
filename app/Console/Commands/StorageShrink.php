<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Engines\Image\ImageEngine;
use App\Core\Platform\StorageUsage;
use App\Models\Attachment;
use App\Models\Company;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * ⭐ আগে তোলা ছবি ছোট করা — কেবল হাতে চালালে, কখনো নিজে থেকে নয় (মালিক, ২০ ডিসেম্বর ২০২৬: স্টোরেজ)।
 *
 * ⓘ ডিফল্টে কেবল দেখায় কত বাঁচবে; `--apply` দিলে তবেই লেখে। ⓘ কেবল JPEG/PNG ছবি — PDF, Excel, আগেই WebP হওয়া ছবি ছোঁয়া
 *   হয় না। ⓘ নতুনটা পুরনোর চেয়ে ছোট হলে তবেই বসে: নতুন ফাইল লেখা, সারির পথ/ধরন/মাপ/ছাপ বদল, তারপর পুরনো ফাইল মোছা,
 *   আর কোম্পানির চলতি মোট থেকে বাঁচা বাইট বাদ ([[StorageUsage::freed()]])। ⛔ নামটা (original_name) বদলায় না।
 */
class StorageShrink extends Command
{
    protected $signature = 'abos:storage-shrink
        {--company= : কেবল একটা কোম্পানির কোড, খালি হলে সবগুলো}
        {--apply : সত্যিই লেখা — না দিলে কেবল হিসাব দেখায়}';

    protected $description = 'আগে তোলা JPEG/PNG সংযুক্তি ১২০০px WebP-তে ছোট করে (হাতে চালানো)';

    public function handle(ImageEngine $images): int
    {
        $apply = (bool) $this->option('apply');
        $disk = Storage::disk(StorageUsage::DISK);
        $companyId = null;

        if ($this->option('company')) {
            $companyId = Company::query()->withoutGlobalScopes()->where('code', $this->option('company'))->value('id');
            if ($companyId === null) {
                $this->error('কোনো কোম্পানি পাওয়া যায়নি।');

                return self::FAILURE;
            }
        }

        $seen = 0;
        $changed = 0;
        $saved = 0;

        Attachment::query()->withoutGlobalScopes()
            ->when($companyId !== null, fn ($q) => $q->where('company_id', $companyId))
            ->whereIn('mime_type', ['image/jpeg', 'image/png'])
            ->orderBy('id')
            ->chunkById(200, function ($rows) use ($images, $disk, $apply, &$seen, &$changed, &$saved): void {
                foreach ($rows as $row) {
                    $old = (string) $row->stored_path;
                    if ($old === '' || ! $disk->exists($old)) {
                        continue;
                    }
                    $seen++;

                    try {
                        $source = $disk->path($old);
                        if (! $images->reads($source)) {
                            continue;
                        }
                        $before = (int) $disk->size($old);
                        $bytes = $images->smaller($source);
                    } catch (Throwable) {
                        continue;
                    }

                    if ($bytes === '' || strlen($bytes) >= $before) {
                        continue;
                    }

                    $changed++;
                    $saved += $before - strlen($bytes);
                    if (! $apply) {
                        continue;
                    }

                    [$ext, $mime] = ImageEngine::isWebp($bytes) ? ['webp', 'image/webp'] : ['jpg', 'image/jpeg'];
                    $new = (string) preg_replace('/\.[^.\/]+$/', '', $old).'.'.$ext;
                    if ($new === $old) {
                        $new = (string) preg_replace('/\.[^.\/]+$/', '', $old).'-s.'.$ext;
                    }

                    $disk->put($new, $bytes);
                    Attachment::query()->withoutGlobalScopes()->whereKey($row->getKey())->update([
                        'stored_path' => $new,
                        'mime_type' => $mime,
                        'extension' => $ext,
                        'size_bytes' => strlen($bytes),
                        'checksum' => hash('sha256', $bytes),
                    ]);
                    $disk->delete($old);
                    StorageUsage::freed((int) $row->company_id, $before - strlen($bytes));
                }
            });

        $this->line(($apply ? 'ছোট করা হলো' : 'ছোট করা যায়').": {$changed} / {$seen} ছবি, বাঁচে ".StorageUsage::human($saved));
        if (! $apply && $changed > 0) {
            $this->line('লিখতে হলে --apply দিয়ে আবার চালান।');
        }

        return self::SUCCESS;
    }
}
