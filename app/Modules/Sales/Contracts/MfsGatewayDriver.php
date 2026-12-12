<?php

declare(strict_types=1);

namespace App\Modules\Sales\Contracts;

use App\Modules\Sales\Models\MfsPayment;

/**
 * ⭐ MFS চেকআউটের একটা পথ — বিকাশ/নগদ/রকেট (১২ ডিসেম্বর ২০২৬; কার্ড মেশিনের যমজ, [[CardTerminalDriver]])।
 *
 * ⓘ আসল প্রদানকারীর API এলে সে একটা নতুন পথ হয়ে [[MfsGatewayDrivers]]-এ বসে; অঙ্কের পাহারা, TrxID একবারই, রসিদে খরচ —
 *   সবার এক ([[MfsPaymentService]])।
 */
interface MfsGatewayDriver
{
    /** পথের নাম — `sal_mfs_gateways.driver` */
    public function key(): string;

    /**
     * চেকআউট খোলা — গ্রাহককে দেখানোর লিংক বা QR-এর লেখা; হাতের পথে কিছু নয়।
     *
     * @return array{url: ?string, qr: ?string}
     */
    public function create(MfsPayment $payment): array;

    /** প্রদানকারীর চোখে এখনকার অবস্থা — `pending|paid|failed|cancelled` */
    public function verify(MfsPayment $payment): string;

    /** ক্যাশিয়ার কি গ্রাহকের ফোনের TrxID হাতে লিখতে পারেন? জোড়া পথে না — ফল আসে প্রদানকারীর সইয়ে। */
    public function allowsByHand(MfsPayment $payment): bool;
}
