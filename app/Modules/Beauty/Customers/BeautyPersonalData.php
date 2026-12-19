<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Customers;

use App\Core\Contracts\HoldsCustomerPersonalData;
use App\Core\Platform\StorageUsage;
use App\Models\Attachment;
use App\Modules\Beauty\Models\Consent;
use App\Modules\Beauty\VisitRecord\BeautyVisitRecordStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * ⭐ বিউটির ভাগ — গ্রাহকের "কী রাখি" ফাইলে আর "মুছে দিন"-এ (পরিকল্পনা ৪৩; ১৯ ডিসেম্বর ২০২৬; [[HoldsCustomerPersonalData]])।
 *
 * ⓘ আগে CRM-এর অনুরোধে কেবল CRM-এর তথ্য যেত — অ্যালার্জি, প্যাচ-টেস্ট, রঙের ফর্মুলা, সম্মতিপত্রের উত্তর, রিভিউ, আগে/পরের ছবি
 *   কোনোটাই ফাইলে যেত না, মুছতও না।
 * ⛔ মোছা: মানুষটার কথা, নোট, স্বাস্থ্য, সই আর ছবি (ছবির ফাইলও, চিরতরে)। বুকিংয়ের দিন-সময়, সেবা, দাম, আগাম-দায় থাকে — খাতা।
 * ⛔ প্রতিটা প্রশ্ন কোম্পানি ধরে।
 */
final class BeautyPersonalData implements HoldsCustomerPersonalData
{
    public const ERASED = '[erased]';

    public function section(): string
    {
        return 'beauty';
    }

    public function export(int $companyId, int $customerId): array
    {
        $lineIds = $this->lineIds($companyId, $customerId);

        return [
            'profile' => DB::table('bw_customer_profiles')->where('company_id', $companyId)->where('customer_id', $customerId)
                ->get(['preferences', 'allergies', 'patch_test_on', 'patch_test_result', 'sensitive_note'])->map(fn ($r) => (array) $r)->all(),
            'colour_formulas' => DB::table('bw_colour_formulas')->where('company_id', $companyId)->where('customer_id', $customerId)
                ->orderBy('done_on')->get(['done_on', 'shades', 'note'])->map(fn ($r) => (array) $r)->all(),
            'consents' => DB::table('bw_profile_consents')->where('company_id', $companyId)->where('customer_id', $customerId)
                ->orderBy('id')->get(['channel', 'granted', 'source', 'created_at'])->map(fn ($r) => (array) $r)->all(),
            'consent_forms' => Consent::query()->withoutGlobalScopes()->where('company_id', $companyId)->where('customer_id', $customerId)
                ->whereNotNull('signed_at')->orderBy('id')->get()
                ->map(fn (Consent $c) => ['signed_at' => (string) $c->signed_at, 'signer_name' => $c->signer_name, 'questions' => $c->questions,
                    'answers' => $c->answers, 'photo_consent' => (bool) $c->photo_consent, 'signed' => $c->signature !== null])->all(),
            'family' => DB::table('bw_family_members')->where('company_id', $companyId)
                ->where(fn ($q) => $q->where('head_customer_id', $customerId)->orWhere('member_customer_id', $customerId))
                ->get(['head_customer_id', 'member_customer_id', 'relation'])->map(fn ($r) => (array) $r)->all(),
            'visits' => DB::table('bw_appointments')->where('company_id', $companyId)->where('customer_id', $customerId)
                ->orderBy('starts_at')->get(['id', 'starts_at', 'state', 'channel', 'notes'])->map(fn ($r) => (array) $r)->all(),
            'visit_notes' => DB::table('bw_appointment_lines')->where('company_id', $companyId)->whereIn('id', $lineIds)->whereNotNull('after_note')
                ->get(['appointment_id', 'service_id', 'after_note'])->map(fn ($r) => (array) $r)->all(),
            'photos' => BeautyVisitRecordStore::photos($lineIds)->withoutGlobalScopes()->where('company_id', $companyId)
                ->get(['public_id', 'source_entity', 'created_at'])->map(fn (Attachment $a) => $a->only(['public_id', 'source_entity', 'created_at']))->all(),
            'reviews' => DB::table('bw_reviews')->where('company_id', $companyId)->where('customer_id', $customerId)
                ->get(['rating', 'comment', 'created_at'])->map(fn ($r) => (array) $r)->all(),
        ];
    }

    public function erase(int $companyId, int $customerId): array
    {
        $lineIds = $this->lineIds($companyId, $customerId);
        $done = [
            'profile' => DB::table('bw_customer_profiles')->where('company_id', $companyId)->where('customer_id', $customerId)
                ->update(['preferences' => null, 'allergies' => null, 'patch_test_on' => null, 'patch_test_result' => null, 'sensitive_note' => null]),
            'colour_formulas' => DB::table('bw_colour_formulas')->where('company_id', $companyId)->where('customer_id', $customerId)
                ->update(['shades' => self::ERASED, 'note' => null]),
            'consent_forms' => DB::table('bw_consents')->where('company_id', $companyId)->where('customer_id', $customerId)
                ->update(['signer_name' => null, 'phone' => null, 'answers' => null, 'signature' => null]),
            'visits' => DB::table('bw_appointments')->where('company_id', $companyId)->where('customer_id', $customerId)->update(['notes' => null]),
            'visit_notes' => DB::table('bw_appointment_lines')->where('company_id', $companyId)->whereIn('id', $lineIds)->update(['after_note' => null]),
            'reviews' => DB::table('bw_reviews')->where('company_id', $companyId)->where('customer_id', $customerId)->update(['comment' => null]),
            'queue_tickets' => DB::table('bw_queue_tickets')->where('company_id', $companyId)->where('customer_id', $customerId)
                ->update(['name' => null, 'phone' => null]),
            'photos' => 0,
        ];

        // ⛔ আগে/পরের ছবি — চিরতরে, ফাইলসহ ([[CallRecordings::forget()]]-এর মতো); নরম মোছা মুখের ছবি রেখে দিত
        BeautyVisitRecordStore::photos($lineIds)->withoutGlobalScopes()->where('company_id', $companyId)->orderBy('id')->get()
            ->each(function (Attachment $a) use (&$done): void {
                if ($a->stored_path) {
                    Storage::disk('local')->delete((string) $a->stored_path);
                    StorageUsage::freed((int) $a->company_id, (int) $a->size_bytes);
                }
                $a->forceDelete();
                $done['photos']++;
            });

        return $done;
    }

    /** @return list<int> */
    private function lineIds(int $companyId, int $customerId): array
    {
        return DB::table('bw_appointment_lines as l')->join('bw_appointments as a', 'a.id', '=', 'l.appointment_id')
            ->where('l.company_id', $companyId)->where('a.company_id', $companyId)->where('a.customer_id', $customerId)
            ->pluck('l.id')->map(fn ($id) => (int) $id)->all();
    }
}
