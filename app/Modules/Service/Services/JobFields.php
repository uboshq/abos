<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Core\Services\CustomFieldService;
use App\Core\Support\CompanyContext;
use App\Models\CustomField;
use App\Models\CustomFieldValue;
use App\Modules\Service\Models\JobCard;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ সার্ভিসের ফাঁক ৬৭ (১৯ ডিসেম্বর ২০২৬) — যন্ত্রের ধরন ধরে জমার ফর্মে দোকানের নিজের ঘর (RepairDesk-এর custom fields):
 *   যেমন ল্যাপটপে "চার্জারের ওয়াট", ফোনে "স্ক্রিন-লকের ধরন", ঘড়িতে "স্ট্র্যাপ আছে কি না"।
 *
 * ⓘ নতুন ইঞ্জিন নয় — ABOS-এর নিজস্ব ঘরের ইঞ্জিন ([[CustomFieldService]]), entity = 'svc_job:{device_type}'
 *   ([[JobCard::customFieldEntity()]])। যাচাই (সংখ্যা, তারিখ, বাছাই, দরকারি) সেখানেই; ভুল হলে জমার পুরো লেনদেন ফেরে।
 * ⛔ সীমা: ধরনপিছু ২০টা ঘর। ঘর মোছা নয়, অবসর — পুরনো কাজের লেখা থাকে, পাতা আর স্লিপে দেখায়।
 */
final class JobFields
{
    public const MAX_FIELDS = 20;

    public function __construct(private readonly CustomFieldService $fields) {}

    public static function entity(string $deviceType): string
    {
        return 'svc_job:'.$deviceType;
    }

    /**
     * ⓘ জমার ফর্মের জন্য — প্রতিটা যন্ত্রের ধরনের চালু ঘর
     *
     * @return array<string, Collection<int, CustomField>>
     */
    public function forForm(): array
    {
        $out = [];
        foreach (JobCard::DEVICE_TYPES as $type) {
            $fields = $this->fields->fieldsFor(self::entity($type));
            if ($fields->isNotEmpty()) {
                $out[$type] = $fields;
            }
        }

        return $out;
    }

    /**
     * ⓘ জমার সময় — কেবল বাছা যন্ত্রের ধরনের ঘর; ইঞ্জিনের ভুলের চাবি ফর্মের ঘরের নামে ('custom.{ধরন}.{key}')
     *
     * @param  array<string, mixed>  $input  ফর্মের custom[{ধরন}]
     */
    public function save(JobCard $job, array $input): void
    {
        try {
            $this->fields->save($job, $input);
        } catch (ValidationException $e) {
            $messages = [];
            foreach ($e->errors() as $key => $list) {
                $messages[str_starts_with($key, 'custom.') ? 'custom.'.$job->device_type.'.'.substr($key, 7) : $key] = $list;
            }
            throw ValidationException::withMessages($messages);
        }
    }

    /**
     * ⓘ কাজের পাতা আর স্লিপের জন্য — লেখা থাকা ঘর (অবসরের ঘরও, পুরনো কাজের লেখা হারায় না), ঘরের ক্রমে
     *
     * @return list<array{label: string, value: string}>
     */
    public function shown(JobCard $job): array
    {
        $values = CustomFieldValue::query()->where('entity', $job->customFieldEntity())->where('entity_id', $job->id)
            ->with('field')->get()->filter(fn (CustomFieldValue $v) => $v->field !== null)
            ->sortBy(fn (CustomFieldValue $v) => [(int) $v->field->sort, (int) $v->field->id]);

        return $values->map(fn (CustomFieldValue $v): array => [
            'label' => $v->field->label(),
            'value' => $v->field->type === 'boolean' ? (string) __('service::field.cf_yes_no.'.($v->value === '1' ? 'yes' : 'no')) : (string) $v->value,
        ])->values()->all();
    }

    /** @return Collection<int, CustomField> সেটিংয়ের পাতার জন্য — চালু আর অবসরের, সব */
    public function all(string $deviceType): Collection
    {
        return CustomField::query()->where('entity', self::entity($deviceType))->orderByDesc('is_active')->orderBy('sort')->orderBy('id')->get();
    }

    /** @param  array{key?: string, label_en?: string, label_bn?: ?string, type?: string, options?: ?string, is_required?: bool}  $data */
    public function add(string $deviceType, array $data): CustomField
    {
        $this->mustBe(in_array($deviceType, JobCard::DEVICE_TYPES, true), 'device_type', 'service::validation.cf_device_unknown');
        $key = trim((string) ($data['key'] ?? ''));
        $type = (string) ($data['type'] ?? 'text');
        $this->mustBe(preg_match('/^[a-z][a-z0-9_]{0,63}$/', $key) === 1, 'key', 'service::validation.cf_key');
        $this->mustBe(trim((string) ($data['label_en'] ?? '')) !== '', 'label_en', 'service::validation.cf_label');
        $this->mustBe(in_array($type, CustomFieldService::TYPES, true), 'type', 'service::validation.cf_type');
        $options = array_values(array_unique(array_filter(array_map('trim', explode(',', (string) ($data['options'] ?? ''))), fn ($o) => $o !== '')));
        $this->mustBe($type !== 'select' || count($options) >= 2, 'options', 'service::validation.cf_options');

        return DB::transaction(function () use ($deviceType, $key, $type, $options, $data): CustomField {
            $entity = self::entity($deviceType);
            $taken = CustomField::query()->where('entity', $entity)->lockForUpdate()->get(['id', 'key']);
            $this->mustBe($taken->count() < self::MAX_FIELDS, 'key', 'service::validation.cf_full', ['n' => self::MAX_FIELDS]);
            $this->mustBe(! $taken->contains('key', $key), 'key', 'service::validation.cf_key_taken');

            return CustomField::query()->create([
                'company_id' => CompanyContext::id(), 'entity' => $entity, 'key' => $key,
                'label_en' => mb_substr(trim((string) $data['label_en']), 0, 120),
                'label_bn' => mb_substr(trim((string) ($data['label_bn'] ?? '')) ?: trim((string) $data['label_en']), 0, 120),
                'type' => $type, 'options' => $type === 'select' ? $options : null,
                'is_required' => (bool) ($data['is_required'] ?? false), 'is_active' => true, 'sort' => $taken->count() + 1,
            ]);
        });
    }

    /** ⓘ অবসর বা আবার চালু — মোছা নয়, পুরনো কাজের লেখা থাকে */
    public function toggle(string $deviceType, int $fieldId): CustomField
    {
        $field = CustomField::query()->where('entity', self::entity($deviceType))->findOrFail($fieldId);
        $field->is_active = ! $field->is_active;
        $field->save();

        return $field;
    }

    /** @param  array<string, mixed>  $replace */
    private function mustBe(bool $ok, string $key, string $message, array $replace = []): void
    {
        if (! $ok) {
            throw ValidationException::withMessages([$key => __($message, $replace)]);
        }
    }
}
