<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * ⭐ "কীভাবে এল"-এ বাংলা QR আর পে-বিল ছিল না (মালিক, ১২ ডিসেম্বর ২০২৬)।
 *
 * মালিকের কথা: বাংলা QR আলাদা কোনো উপায় নয় — গ্রাহক বিকাশ, রকেট, যেকোনো MFS বা যেকোনো ব্যাংকের অ্যাপ থেকে দেন, টাকা জমা হয়
 * আমাদের একটা হিসাবে। তাই হিসাব (পেমেন্ট পদ্ধতি) একবারই, আর টাকার সাথে লেখা থাকে কীভাবে এল: পে-বিল/সরাসরি, বাংলা QR, না
 * ব্যাংক ট্রান্সফার। ব্যাংক ট্রান্সফারের পথ (ONLINE, NPSB, BEFTN, RTGS) আগে থেকেই আছে; এখানে বাকি দুটো, আর কার্ড মেশিন।
 *
 * ⓘ নাম NEXUS-এর সাথে এক (BANGLA_QR, PAY_BILL) — দুই সফটওয়্যারে একই নিয়ম (Nexus CO, ১২ ডিসেম্বর ২০২৬)।
 * ⓘ BANGLA_QR-এর applies_to খালি — ব্যাংক আর MFS দুই হিসাবেই চলে (নগদে কাউন্টার নিজেই থামায়); PAY_BILL কেবল MFS-এ।
 * ⓘ চলমান কোম্পানির জন্য এখানে বসানো, কারণ শুরুর তালিকা একটা সারি থাকলেই আর বসায় না; যার আছে তার ছোঁয়া হয় না।
 */
return new class extends Migration
{
    /** @var list<array{0: string, 1: string, 2: string, 3: string|null}> */
    private const MODES = [
        ['BANGLA_QR', 'Bangla QR', 'বাংলা QR', null],
        ['PAY_BILL', 'Pay bill / Merchant pay', 'পে-বিল / সরাসরি', 'mfs'],
        // ⭐ কার্ড মেশিনও "কীভাবে এল"-এর একটা — একই ব্যাংকের হিসাবে ট্রান্সফারও আসে, তাই মেশিনের চার্জ কেবল এই পথে লাগে
        //   ([[CardChargeService]])
        ['CARD', 'Card machine', 'কার্ড মেশিন', 'bank'],
    ];

    public function up(): void
    {
        $now = now();

        foreach (DB::table('companies')->pluck('id') as $companyId) {
            foreach (self::MODES as [$code, $en, $bn, $appliesTo]) {
                $exists = DB::table('mdm_transfer_modes')->where('company_id', $companyId)->where('code', $code)->exists();

                if ($exists) {
                    continue;
                }

                DB::table('mdm_transfer_modes')->insert([
                    'public_id' => (string) Str::uuid7(),
                    'company_id' => $companyId,
                    'code' => $code,
                    'name_en' => $en,
                    'name_bn' => $bn,
                    'applies_to' => $appliesTo,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        // ⓘ কোনো টাকায় ব্যবহার হয়ে গেলে মোছা যায় না — খাতার সারি তখন অর্থহীন পথ দেখাত
        $used = DB::table('vouchers')->whereNotNull('transfer_mode_id')->pluck('transfer_mode_id')->all();

        DB::table('mdm_transfer_modes')
            ->whereIn('code', array_column(self::MODES, 0))
            ->whereNotIn('id', $used)
            ->delete();
    }
};
