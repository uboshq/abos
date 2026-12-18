<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Services\PartyMessageDispatcher;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\PartyMessage;
use App\Models\PartyMessageTemplate;
use App\Modules\Sales\Models\RefillReminder;
use Illuminate\Console\Command;

/**
 * ⭐ আবার কেনার মনে-করানো SMS — যার দিন এসেছে (অ্যাপোলোর Refill Reminder, মালিক ১৮ ডিসেম্বর ২০২৬)।
 *
 * ⓘ অফিসের ফোন-পথে যায় ([[PartyMessageDispatcher::viaSms()]]); SMS বন্ধ বা নম্বর বাংলাদেশের মোবাইল না হলে "বাদ" — আর ঘোরে না।
 * ⓘ ঘণ্টায় একবার; একটা সারি একবারই যায় (অবস্থা `waiting` থেকে সরে)।
 */
final class RefillReminders extends Command
{
    protected $signature = 'abos:refill-reminders';

    protected $description = 'Send the buy-again reminder SMS for medicine bills whose day has come';

    public function handle(PartyMessageDispatcher $dispatcher): int
    {
        $sent = 0;

        foreach (Company::query()->pluck('id') as $companyId) {
            try {
                $sent += (int) CompanyContext::forCompany((int) $companyId, fn () => $this->runFor($dispatcher));
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $this->info("sent={$sent}");

        return self::SUCCESS;
    }

    private function runFor(PartyMessageDispatcher $dispatcher): int
    {
        $sent = 0;
        $company = Company::query()->find(CompanyContext::id());

        RefillReminder::query()->where('status', RefillReminder::WAITING)->whereDate('due_on', '<=', now()->toDateString())
            ->with('invoice')->orderBy('id')->limit(200)->get()
            ->each(function (RefillReminder $row) use ($dispatcher, $company, &$sent): void {
                // ⓘ বিল মোছা/বাতিল/অচূড়ান্ত বা ফেরত এসেছে — আর মনে করানো নয়
                $invoice = $row->invoice;
                $gone = $invoice === null || $invoice->cancelled_at !== null
                    || ! in_array((string) $invoice->status, \App\Core\Support\DocumentStatus::POSTED, true)
                    || \App\Modules\Sales\Models\SalesReturn::query()->where('sales_invoice_id', $invoice->id)->whereIn('status', \App\Core\Support\DocumentStatus::POSTED)->exists();
                // ⛔ কাউন্টার নম্বরটা যেমন লেখা তেমন রাখে (01711000000); অফিসের ফোনের পাহারা চায় দেশের কোডসহ (8801…) — না মেলালে
                //   ঠিকঠাক বিলও বাদ পড়ত (Mac fa20)
                $phone = (string) (\App\Core\Services\PartyMessages::phone((string) $row->phone) ?? '');
                if ($gone || ! $dispatcher->smsOn() || ! PartyMessageDispatcher::isBangladeshMobile($phone)) {
                    $row->forceFill(['status' => RefillReminder::SKIPPED])->save();

                    return;
                }

                $message = PartyMessage::query()->create([
                    'company_id' => $row->company_id,
                    'branch_id' => $row->branch_id,
                    'channel' => PartyMessageTemplate::SMS,
                    'document_type' => 'sales_invoice',
                    'document_id' => $row->invoice_id,
                    'document_no' => $row->invoice?->document_no,
                    'party_type' => 'customer',
                    'party_id' => $row->customer_id,
                    'party_name' => $row->name,
                    'phone' => $phone,
                    'locale' => 'bn',
                    'body' => (string) __('sales::counter.refill_sms', [
                        'shop' => (string) ($company?->name_bn ?: $company?->name_en),
                        'no' => (string) $row->invoice?->document_no,
                    ], 'bn'),
                    'rule' => 'refill',
                ]);

                $dispatcher->viaSms($message);
                $row->forceFill(['status' => RefillReminder::SENT, 'party_message_id' => $message->id])->save();
                $sent++;
            });

        return $sent;
    }
}
