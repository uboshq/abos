<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Models\User;
use App\Modules\Crm\Models\AssignmentMember;
use App\Modules\Crm\Models\AssignmentRule;
use App\Modules\MasterData\Models\Location;
use App\Modules\Sales\Models\Lead;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * ⭐ বণ্টন-নিয়ম লেখা ([[LeadAssignment]] পড়ে) — নিয়ম আর তার সদস্য, পালার ক্রম, একজনের সীমা (max_open), চালু/বন্ধ।
 * ⓘ CO, পঞ্চম ফাঁক ৩৭-এর পরে: "a rule nobody can set from a screen is not a feature"।
 * ⛔ সদস্য কেবল এই কোম্পানির চালু মানুষ; এলাকা কেবল এই কোম্পানির; সারি তালা দিয়ে লেখা।
 */
final class AssignmentRules
{
    public const METHODS = ['one_person', 'round_robin', 'least_loaded'];

    /**
     * @param  array{name: string, sort_order: int, source: ?string, location_id: ?int, method: string, is_active: bool}  $data
     */
    public function save(int $companyId, array $data, ?AssignmentRule $rule = null): AssignmentRule
    {
        $name = trim($data['name']);
        $this->mustBe($name !== '' && mb_strlen($name) <= 120, 'A rule needs a name.');
        $this->mustBe(in_array($data['method'], self::METHODS, true), 'Unknown method.');
        $this->mustBe($data['source'] === null || in_array($data['source'], Lead::SOURCES, true), 'Unknown source.');
        $this->mustBe($data['location_id'] === null || Location::query()->where('company_id', $companyId)->whereKey($data['location_id'])->exists(),
            'Unknown area.');
        $row = ['company_id' => $companyId, 'name' => $name, 'sort_order' => max(0, min(9999, $data['sort_order'])), 'source' => $data['source'],
            'location_id' => $data['location_id'], 'method' => $data['method'], 'is_active' => $data['is_active']];

        return DB::transaction(function () use ($rule, $row): AssignmentRule {
            if ($rule === null) {
                return AssignmentRule::query()->create($row);
            }
            $locked = AssignmentRule::query()->whereKey($rule->id)->lockForUpdate()->firstOrFail();
            $locked->forceFill($row)->save();

            return $locked;
        });
    }

    /**
     * সদস্যদের পুরো তালিকা একবারে — তালিকায় নেই এমন সদস্য সরে যান।
     *
     * @param  list<array{user_id: int, sort_order: int, max_open: ?int}>  $members
     */
    public function members(AssignmentRule $rule, array $members): void
    {
        $ids = array_map(fn (array $m): int => (int) $m['user_id'], $members);
        $this->mustBe(count($ids) === count(array_unique($ids)), 'A person is in a rule once.');
        $allowed = User::query()->whereIn('id', $ids ?: [0])->where('is_active', true)
            ->whereHas('companies', fn ($q) => $q->whereKey($rule->company_id))->count();
        $this->mustBe($allowed === count($ids), 'Members are active people of this company.');
        foreach ($members as $m) {
            $this->mustBe($m['max_open'] === null || ($m['max_open'] >= 1 && $m['max_open'] <= 9999), 'A limit is 1 to 9999, or empty.');
        }

        DB::transaction(function () use ($rule, $members, $ids): void {
            AssignmentRule::query()->whereKey($rule->id)->lockForUpdate()->firstOrFail();
            AssignmentMember::query()->where('rule_id', $rule->id)->whereNotIn('user_id', $ids ?: [0])->delete();
            foreach ($members as $m) {
                AssignmentMember::query()->updateOrCreate(['rule_id' => $rule->id, 'user_id' => (int) $m['user_id']],
                    ['company_id' => $rule->company_id, 'sort_order' => max(0, min(9999, (int) $m['sort_order'])), 'max_open' => $m['max_open']]);
            }
        });
    }

    public function toggle(AssignmentRule $rule): AssignmentRule
    {
        return DB::transaction(function () use ($rule): AssignmentRule {
            $row = AssignmentRule::query()->whereKey($rule->id)->lockForUpdate()->firstOrFail();
            $row->forceFill(['is_active' => ! $row->is_active])->save();

            return $row;
        });
    }

    private function mustBe(bool $ok, string $message): void
    {
        if (! $ok) {
            throw new InvalidArgumentException($message);
        }
    }
}
