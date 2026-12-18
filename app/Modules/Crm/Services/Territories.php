<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Models\User;
use App\Modules\Crm\Models\Territory;
use App\Modules\Crm\Models\TerritoryMember;
use App\Modules\Sales\Models\Lead;
use App\Modules\Sales\Services\LeadService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * CRM বাড়তি অংশ — এলাকা (NEXUS-এ এলাকা = এলাকার গাছের ডাল, "an area narrows to customers placed in that area or below it"):
 *
 * - এলাকা = mdm_locations-এর একটা ডাল + নাম + ম্যানেজার + দল; এক ডালে একটাই এলাকা।
 * - কোনো জায়গা কার: সেই জায়গা থেকে ওপরের দিকে হেঁটে প্রথম যে এলাকা পড়ে (সবচেয়ে কাছেরটা)।
 * - ভেতরের জায়গা: ডাল আর তার নিচের সব — রিপোর্ট আর তালিকা সরু করতে।
 * - দল বদলালে খোলা লিড এক হাত থেকে আরেক হাতে (realign) — LeadService দিয়েই, প্রতিটা আলাদা, খাতায় থাকে।
 * ⓘ বণ্টনের নিয়মে এলাকা আগেই আছে ([[LeadAssignment]]) — এখানে আবার নয়।
 * ⛔ গ্রাহকের বিক্রয়কর্মী (ডিলারের দেয়াল) এখানে বদলায় না — সেটা Customer মডিউলের কাজ।
 */
final class Territories
{
    private const MAX_DEPTH = 12;

    public function __construct(private readonly LeadService $leads) {}

    /** @param list<int> $memberIds */
    public function save(int $companyId, string $name, int $locationId, ?int $managerId = null, array $memberIds = [], ?Territory $territory = null): Territory
    {
        $this->mustBe(trim($name) !== '', 'A territory needs a name.');
        $this->mustBe(DB::table('mdm_locations')->where('id', $locationId)->where('company_id', $companyId)->exists(), 'Pick an area of this company.');
        $taken = Territory::query()->where('company_id', $companyId)->where('location_id', $locationId)
            ->when($territory !== null, fn ($q) => $q->whereKeyNot($territory->id))->exists();
        $this->mustBe(! $taken, 'This area already has a territory.');
        foreach (array_filter([$managerId, ...$memberIds]) as $userId) {
            $this->mustBe(User::query()->whereKey($userId)->where('is_active', true)->exists(), "User {$userId} is not active.");
        }

        return DB::transaction(function () use ($companyId, $name, $locationId, $managerId, $memberIds, $territory) {
            $territory ??= new Territory(['company_id' => $companyId]);
            $territory->fill(['name' => trim($name), 'location_id' => $locationId, 'manager_user_id' => $managerId, 'is_active' => true]);
            $territory->save();

            $keep = array_values(array_unique(array_map('intval', $memberIds)));
            TerritoryMember::query()->where('territory_id', $territory->id)->whereNotIn('user_id', $keep)->get()->each->delete();
            foreach ($keep as $userId) {
                TerritoryMember::query()->firstOrCreate(['territory_id' => $territory->id, 'user_id' => $userId], ['company_id' => $companyId]);
            }

            return $territory;
        });
    }

    /** ⭐ এই জায়গা কোন এলাকার — সবচেয়ে কাছের ওপরের এলাকা */
    public function coverFor(int $companyId, ?int $locationId): ?Territory
    {
        $at = $locationId;
        for ($i = 0; $i < self::MAX_DEPTH && $at !== null && $at !== 0; $i++) {
            $territory = Territory::query()->where('company_id', $companyId)->where('location_id', $at)->where('is_active', true)->first();
            if ($territory !== null) {
                return $territory;
            }
            $parent = DB::table('mdm_locations')->where('company_id', $companyId)->where('id', $at)->value('parent_id');
            $at = $parent !== null ? (int) $parent : null;
        }

        return null;
    }

    /** @return list<int> ডাল আর তার নিচের সব জায়গা */
    public function places(Territory $territory): array
    {
        $out = [(int) $territory->location_id];
        $level = $out;
        for ($i = 0; $i < self::MAX_DEPTH && $level !== []; $i++) {
            $level = DB::table('mdm_locations')->where('company_id', $territory->company_id)->whereIn('parent_id', $level)
                ->pluck('id')->map(fn ($v) => (int) $v)->reject(fn (int $id) => in_array($id, $out, true))->values()->all();
            array_push($out, ...$level);
        }

        return $out;
    }

    /** @return list<int> দলের সবাই, ম্যানেজারসহ */
    public function people(Territory $territory): array
    {
        $ids = TerritoryMember::query()->where('territory_id', $territory->id)->pluck('user_id')->map(fn ($v) => (int) $v)->all();
        if ($territory->manager_user_id !== null) {
            $ids[] = (int) $territory->manager_user_id;
        }

        return array_values(array_unique($ids));
    }

    /** ⭐ এলাকার খোলা লিড এক হাত থেকে আরেক হাতে; ফেরত: কয়টা সরল */
    public function realignLeads(Territory $territory, int $fromUserId, int $toUserId, User $actor): int
    {
        $this->mustBe($actor->can('sales.lead.manage'), 'Only someone who manages leads hands them over.');
        $this->mustBe(User::query()->whereKey($toUserId)->where('is_active', true)->exists(), 'Hand the leads to an active user.');
        $leads = Lead::query()->withoutGlobalScopes()->where('company_id', $territory->company_id)
            ->where('owner_user_id', $fromUserId)->whereIn('location_id', $this->places($territory))
            ->whereIn('status', [Lead::NEW, Lead::CONTACTED, Lead::QUALIFIED])->orderBy('id')->get();

        foreach ($leads as $lead) {
            $this->leads->update($lead, ['owner_user_id' => $toUserId, 'status' => $lead->status], $actor);
        }

        return $leads->count();
    }

    private function mustBe(bool $ok, string $message): void
    {
        if (! $ok) {
            throw new InvalidArgumentException($message);
        }
    }
}
