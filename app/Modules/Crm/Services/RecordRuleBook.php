<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Contracts\RecordRules;
use App\Core\Support\CompanyContext;
use App\Models\User;
use App\Modules\Crm\Models\RecordRule;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * ⭐ CRM তৃতীয় ফাঁক ১৯ — লিড আর গ্রাহকের রেকর্ডের নিজের নিয়ম (SF Validation Rules) — [[RecordRules]]-এর CRM রূপ।
 *
 * ⓘ বাঁধা ঘর আর বাঁধা নিয়ম (regex নেই — বাইরের লেখা ধাঁধা সার্ভার আটকাতে পারত)। শর্ত দিলে কেবল তখন খাটে
 *   ("উৎস = referral হলে নোট লাগবে")। শাখা ফাঁকা = সব শাখা; রেকর্ডের নিজের শাখার নিয়মই খাটে, হেডারে যা-ই বাছা থাকুক।
 * ⓘ সংখ্যার তুলনা bcmath-এ; ফোন বাংলাদেশের মোবাইল (০১৩–০১৯, ১১ অঙ্ক, +880 চলে)।
 */
final class RecordRuleBook implements RecordRules
{
    /** ঘর => ধরন (text, number, choice) */
    public const FIELDS = [
        'lead' => ['name' => 'text', 'contact_person' => 'text', 'phone' => 'text', 'email' => 'text', 'address' => 'text',
            'source' => 'choice', 'notes' => 'text', 'expected_value' => 'number', 'buying_within_days' => 'number'],
        'customer' => ['name_en' => 'text', 'name_bn' => 'text', 'owner_name' => 'text', 'phone' => 'text', 'email' => 'text',
            'address_en' => 'text', 'address_bn' => 'text', 'customer_type' => 'choice'],
    ];

    /** নিয়ম => মান লাগে কি না */
    public const RULES = ['required' => false, 'min_length' => true, 'max_length' => true, 'digits' => false, 'bd_mobile' => false,
        'email' => false, 'min' => true, 'max' => true, 'one_of' => true, 'either' => true];

    public function check(string $object, array $values, ?int $branchId): void
    {
        $companyId = CompanyContext::id();
        if ($companyId === null || ! isset(self::FIELDS[$object])) {
            return;
        }
        $rules = RecordRule::query()->withoutGlobalScopes()->where('company_id', $companyId)->where('object', $object)->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('branch_id')->when($branchId !== null, fn ($b) => $b->orWhere('branch_id', $branchId)))
            ->orderBy('id')->get();

        $errors = [];
        foreach ($rules as $rule) {
            if ($rule->when_field !== null && ! $this->sameValue($object, $rule->when_field, $values[$rule->when_field] ?? null, (string) $rule->when_value)) {
                continue;
            }
            if (! isset($errors[$rule->field]) && ! $this->holds($rule, $values)) {
                $errors[$rule->field] = $rule->message;
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /** শর্তের মিল — সংখ্যার ঘরে মানে মিলিয়ে ("1000" = "1000.00"), লেখায় বড়-ছোট হাতের অক্ষর আর দুই পাশের ফাঁকা বাদে */
    private function sameValue(string $object, string $field, mixed $raw, string $want): bool
    {
        $have = is_scalar($raw) ? trim((string) $raw) : '';
        $want = trim($want);
        $isNumber = fn (string $v): bool => preg_match('/^-?\d+(\.\d+)?$/', $v) === 1;
        if ((self::FIELDS[$object][$field] ?? 'text') === 'number' && $isNumber($have) && $isNumber($want)) {
            return bccomp($have, $want, 4) === 0;
        }

        return mb_strtolower($have) === mb_strtolower($want);
    }

    /** @param array<string, mixed> $values */
    private function holds(RecordRule $rule, array $values): bool
    {
        $raw = $values[$rule->field] ?? null;
        $text = is_scalar($raw) ? trim((string) $raw) : '';
        $want = (string) $rule->value;
        if ($rule->rule === 'required') {
            return $text !== '';
        }
        if ($rule->rule === 'either') {
            return $text !== '' || trim((string) ($values[$want] ?? '')) !== '';
        }
        if ($text === '') {
            /* ⓘ ফাঁকা ঘর কেবল 'required' আর 'either' আটকায় — বাকিগুলো লেখা থাকলে তবেই */
            return true;
        }
        $number = preg_match('/^-?\d+(\.\d+)?$/', $text) === 1;

        return match ($rule->rule) {
            'min_length' => mb_strlen($text) >= (int) $want,
            'max_length' => mb_strlen($text) <= (int) $want,
            'digits' => preg_match('/^\d+$/', preg_replace('/[\s\-+()]/', '', $text) ?? '') === 1,
            'bd_mobile' => preg_match('/^(?:\+?880|0)1[3-9]\d{8}$/', preg_replace('/[\s\-()]/', '', $text) ?? '') === 1,
            'email' => filter_var($text, FILTER_VALIDATE_EMAIL) !== false,
            'min' => $number && bccomp($text, $want, 4) >= 0,
            'max' => $number && bccomp($text, $want, 4) <= 0,
            'one_of' => in_array(mb_strtolower($text), array_map(fn ($v) => mb_strtolower(trim($v)), explode(',', $want)), true),
            default => true,
        };
    }

    /** @param array{object: string, field: string, rule: string, value?: ?string, when_field?: ?string, when_value?: ?string, message: string, branch_id?: ?int} $data */
    public function save(User $actor, array $data, ?RecordRule $rule = null): RecordRule
    {
        $object = $data['object'];
        $this->mustBe(isset(self::FIELDS[$object]), __('crm::rules.bad_object'));
        $this->mustBe(isset(self::FIELDS[$object][$data['field']]), __('crm::rules.bad_field'));
        $this->mustBe(array_key_exists($data['rule'], self::RULES), __('crm::rules.bad_rule'));
        $value = trim((string) ($data['value'] ?? ''));
        $this->mustBe(! self::RULES[$data['rule']] || $value !== '', __('crm::rules.needs_value'));
        $this->mustBe(! in_array($data['rule'], ['min_length', 'max_length'], true) || preg_match('/^\d{1,4}$/', $value) === 1, __('crm::rules.whole_number'));
        $this->mustBe(! in_array($data['rule'], ['min', 'max'], true) || preg_match('/^-?\d{1,14}(\.\d{1,4})?$/', $value) === 1, __('crm::rules.a_number'));
        /* ⓘ সংখ্যার সীমা কেবল সংখ্যার ঘরে — ফোনে বসালে প্রতিটা লেখাই আটকাত */
        $this->mustBe(! in_array($data['rule'], ['min', 'max'], true) || self::FIELDS[$object][$data['field']] === 'number', __('crm::rules.number_field_only'));
        $this->mustBe($data['rule'] !== 'either' || (isset(self::FIELDS[$object][$value]) && $value !== $data['field']), __('crm::rules.bad_either'));
        $when = filled($data['when_field'] ?? null) ? (string) $data['when_field'] : null;
        $this->mustBe($when === null || isset(self::FIELDS[$object][$when]), __('crm::rules.bad_field'));
        $this->mustBe(trim($data['message']) !== '', __('crm::rules.needs_message'));

        return DB::transaction(function () use ($actor, $data, $rule, $value, $when): RecordRule {
            $rule ??= new RecordRule(['company_id' => CompanyContext::id(), 'created_by' => $actor->id]);
            $rule->fill([
                'branch_id' => filled($data['branch_id'] ?? null) ? (int) $data['branch_id'] : null,
                'object' => $data['object'], 'field' => $data['field'], 'rule' => $data['rule'],
                'value' => self::RULES[$data['rule']] ? $value : null,
                'when_field' => $when, 'when_value' => $when !== null ? trim((string) ($data['when_value'] ?? '')) : null,
                'message' => trim($data['message']), 'is_active' => true,
            ])->save();

            return $rule;
        });
    }

    private function mustBe(bool $ok, string $message): void
    {
        if (! $ok) {
            throw new InvalidArgumentException($message);
        }
    }
}
