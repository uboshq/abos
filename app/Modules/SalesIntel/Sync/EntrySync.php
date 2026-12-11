<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Sync;

use App\Core\Contracts\SyncsToDevices;
use App\Core\Engines\Sync\PushedChange;
use App\Core\Engines\Sync\SyncBatch;
use App\Core\Engines\Sync\SyncPosition;
use App\Core\Engines\Sync\SyncRecord;
use App\Core\Engines\Sync\SyncRejection;
use App\Models\User;
use App\Modules\SalesIntel\Http\Controllers\Connect\PhoneEntryController;
use App\Modules\SalesIntel\Models\Entry;
use App\Modules\SalesIntel\Models\TeamMember;
use App\Modules\SalesIntel\Services\Connect\EntryPayload;
use App\Modules\SalesIntel\Services\EntryService;
use Illuminate\Support\Carbon;

/**
 * ⭐ SR-এর এন্ট্রি নেট ছাড়া — নমুনা v4-এর পর্দা ২২, নিয়ম ২ (মালিক, ৫ ডিসেম্বর ২০২৬: "নেট না পেলে ফোনে জমা, নেট এলে নিজে পাঠায়")।
 *
 * ⓘ ফোনের একই সিঙ্ক-সারি ([[SyncService]]) — নতুন সারি বানানো হয়নি; একই বদল (যন্ত্র + changeId) দুবার এলেও একবার বসে।
 * ⓘ মালিকের ২ সেপ্টেম্বরের নিয়ম ("নেট ছাড়া কেবল অর্ডার") যে চারটা অন্ধতার জন্য — নম্বরের সিরিজ, তাকের মজুদ, ক্রেডিট সীমা,
 *   চলতি দাম — তার কোনোটাতেই এই এন্ট্রি হাত দেয় না: এটা বাজারের খবর, খাতার দাখিলা নয়; নম্বর নেই, মজুদ নড়ে না, আর টাকা সার্ভারে
 *   সার্ভারের দরে ([[EntryPayload]])। তাই পর্দা ২২-এর অনুমোদিত নিয়মে এটা ফোন থেকে আসে।
 * ⛔ ফোনের দরজার একই নিয়ম ([[PhoneEntryController]]): কেবল নিজের, কেবল নতুন; প্রাইমারি নয়; বদল নেটে।
 */
final class EntrySync implements SyncsToDevices
{
    public function __construct(
        private readonly EntryPayload $payload,
        private readonly EntryService $entries,
    ) {}

    public static function module(): string
    {
        return 'sales_intel';
    }

    public static function entityType(): string
    {
        return 'SalesIntelEntry';
    }

    public static function requiredPermission(): string
    {
        return 'sales_intel.entry.create';
    }

    public static function requiredPushPermission(): string
    {
        return 'sales_intel.entry.create';
    }

    /** নিজের এন্ট্রি — অবস্থা আর ফেরতের কারণসহ, যাতে ফোনের "আমার এন্ট্রি" নেট ছাড়াও দেখায় */
    public function pull(User $user, ?Carbon $since, int $limit, ?SyncPosition $after = null): SyncBatch
    {
        $query = Entry::query()->where('created_by', $user->id)->with('distributor:id,code,name')
            ->orderBy('updated_at')->orderBy('id')->limit($limit);

        if ($since !== null) {
            $query->where('updated_at', '>', $since);
        }
        $after?->after($query, $query->qualifyColumn('updated_at'), $query->qualifyColumn('id'));

        $rows = $query->get();

        return SyncBatch::of($rows->map(fn (Entry $e) => new SyncRecord(
            entityType: self::entityType(),
            entityId: (string) $e->public_id,
            payload: [
                'id' => (string) $e->public_id,
                'kind' => $e->kind,
                'mode' => $e->mode,
                'entryDate' => $e->entry_date->toDateString(),
                'distributor' => $e->distributor?->code,
                'status' => $e->status,
                'netAmount' => (string) $e->net_amount,
                'reference' => $e->reference,
                'decisionNote' => $e->getAttribute('decision_note'),
            ],
            updatedAt: \Illuminate\Support\Carbon::instance($e->updated_at ?? $e->created_at ?? now()),
        ))->all(), $rows->count(), $limit, $rows->isEmpty() ? null : SyncPosition::of($rows->last()->updated_at, $rows->last()->id));
    }

    public function acceptsPush(): bool
    {
        return true;
    }

    public function apply(User $user, PushedChange $change): string
    {
        if (! $change->isCreate()) {
            throw SyncRejection::conflict(__('sales_intel::connect.edit_needs_network'));
        }

        $in = $change->payload();
        if (! in_array($in['kind'] ?? null, PhoneEntryController::PHONE_KINDS, true)) {
            throw new SyncRejection(__('sales_intel::connect.kind_not_on_phone'));
        }

        // ⓘ ValidationException নিজেই ফোনের পর্দায় যায় ([[SyncService]]) — নিয়ম নতুন করে লেখা নয়
        $data = $this->payload->resolve($in, 'sr');
        $data['sr_member_id'] ??= TeamMember::query()->where('user_id', $user->id)->where('position', 'sr')->value('id');

        $entry = $this->entries->save($data, $user);
        if (filter_var($in['submit'] ?? false, FILTER_VALIDATE_BOOL)) {
            $entry = $this->entries->submit($entry, $user);
        }

        return (string) $entry->public_id;
    }
}
