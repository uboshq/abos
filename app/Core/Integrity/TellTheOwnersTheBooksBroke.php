<?php

declare(strict_types=1);

namespace App\Core\Integrity;

use App\Core\Engines\Approval\OwnerSelfApproval;
use App\Core\Services\NotificationService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use Illuminate\Support\Facades\Route;

/**
 * ⛔ রাতের যাচাইয়ে খাতা না মিললে মালিক জানেন — ঘণ্টায় আর চিঠিতে।
 *
 * আগে কেবল সার্ভারের লগে লেখা হত: একটা কোম্পানির খাতা টানা ৯৩ রাত মেলেনি, কেউ জানতে পারেননি, আর অন্য কোম্পানির
 * "খাতার যাচাই" পাতা সব পরিষ্কার দেখাত (লাইভ অডিট ১৭ নভেম্বর, খ-১২; ২৯ ডিসেম্বর ২০২৬)।
 *
 * ⓘ একই গরমিলে সপ্তাহে একবার — রোজ বললে মানুষ না-দেখা শিখে যান। নতুন কিছু ভাঙলে সেদিনই।
 */
final class TellTheOwnersTheBooksBroke
{
    public const TYPE = 'accounts.books_broken';

    public function __construct(
        private readonly NotificationService $notices,
        private readonly OwnerSelfApproval $owners,
    ) {}

    /**
     * @param  array<string, string>  $broken  যাচাইয়ের চাবি => মানুষের ভাষায় নাম
     */
    public function tell(Company $company, array $broken): void
    {
        if ($broken === []) {
            return;
        }

        ksort($broken);
        $key = implode(':', [self::TYPE, $company->id, sha1(implode('|', array_keys($broken))), now()->format('o-W')]);

        CompanyContext::forCompany((int) $company->id, fn () => $this->notices->sendMany(
            // ⓘ মালিক কারা — একটাই উৎস, অনুমোদনও এখান থেকেই জানে
            $this->owners->ownersOf((int) $company->id),
            self::TYPE,
            __('core.books_broken.title', ['company' => $company->name()]),
            __('core.books_broken.body', ['count' => count($broken), 'checks' => implode(', ', array_slice(array_values($broken), 0, 3))]),
            Route::has('accounts.integrity') ? route('accounts.integrity') : null,
            key: $key,
        ));
    }
}
