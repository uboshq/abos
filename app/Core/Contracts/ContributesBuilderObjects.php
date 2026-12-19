<?php

declare(strict_types=1);

namespace App\Core\Contracts;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * ⭐ একটা মডিউল "নিজের রিপোর্ট"-এ ([[\App\Modules\Crm\Services\ReportBuilder]]) নিজের তথ্য দেয় — যেমন বিউটির বুকিং, সেবার সারি,
 *   কমিশন, আগাম বিক্রি (পরিকল্পনার সারি ৮১; ২০ ডিসেম্বর ২০২৬)। module.php-র `builder_objects`-এ নিবন্ধন।
 *
 * ⓘ জিনিসের চাবি মডিউলের নামে শুরু (`beauty_bookings`) — CRM-এর নিজের চাবির সাথে মেশে না।
 * ⓘ ঘরের ধরন: text, money, number, date — আর নামওয়ালা ঘর মডিউলের নিজের ধরনে (`beauty_professional`), নাম আসে [[builderNames()]] থেকে।
 * ⛔ সাদা তালিকা — কেবল এখানে বলা ঘর কোয়েরিতে যায়; দেখার দেয়াল (কোম্পানি, শাখা, নিজের সারি) [[builderQuery()]]-এর ভেতরে।
 * ⛔ মডিউল বন্ধ থাকলে [[builderObjects()]] ফাঁকা দেয়।
 */
interface ContributesBuilderObjects
{
    /**
     * @return array<string, array{label: string, permission: string, date: string, fields: array<string, array{type: string, group: bool, label: string}>}>
     */
    public function builderObjects(int $companyId): array;

    /** @return Builder<\Illuminate\Database\Eloquent\Model> এই জিনিসের প্রশ্ন, এই মানুষের দেখার দেয়ালসহ */
    public function builderQuery(string $object, User $user): Builder;

    /**
     * নামওয়ালা ঘরের নাম — এই মডিউলের ধরন হলে, নইলে ফাঁকা
     *
     * @param  list<int|string>  $ids
     * @return array<int|string, string>
     */
    public function builderNames(string $type, array $ids): array;
}
