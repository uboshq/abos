<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Services\CustomFieldService;
use App\Models\Company;
use App\Models\CustomField;
use App\Models\CustomFieldValue;
use App\Modules\Crm\Models\CustomObject;
use App\Modules\Crm\Models\CustomRecord;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Models\Lead;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * ⭐ নিজের ধরনের রেকর্ড (CRM ফাঁক-তালিকা: custom objects, ১৯ ডিসেম্বর ২০২৬) — যেমন "ওয়ারেন্টি কার্ড", "সাইট ভিজিট", "ডিলারের দোকান"।
 *
 * ⓘ এক ইঞ্জিন: ঘরগুলো ABOS-এর নিজস্ব ঘরের ইঞ্জিনে ([[CustomFieldService]]) — ধরন, যাচাই (সংখ্যা, তারিখ, বাছাই, দরকারি)
 *   সব সেখানেই; এখানে কেবল ধরন আর তার সারি। ঘরের entity = 'crm_obj_{id}'।
 * ⛔ সীমা: কোম্পানিতে ২০টা ধরন, ধরনে ৩০টা ঘর — পর্দা আর রপ্তানি যেন ভার না হয়।
 * ⛔ জোড়া গ্রাহক এই শাখারই, জোড়া লিড এই কোম্পানিরই — অন্য শাখার গ্রাহকে রেকর্ড বসে না (মালিকের শাখা-নিয়ম)।
 */
final class CustomObjects
{
    public const MAX_OBJECTS = 20;

    public const MAX_FIELDS = 30;

    public function __construct(private readonly CustomFieldService $fields) {}

    /** @param array{name_en?: string, name_bn?: string|null, links_to?: string} $data */
    public function define(int $companyId, array $data, ?int $by = null): CustomObject
    {
        $name = trim((string) ($data['name_en'] ?? ''));
        $links = (string) ($data['links_to'] ?? 'none');
        $this->mustBe($name !== '' && mb_strlen($name) <= 120, 'A kind of record needs a name (at most 120 letters).');
        $this->mustBe(in_array($links, CustomObject::LINKS, true), 'Link to nothing, a customer or a lead.');

        /* ⛔ কোম্পানির সারিতে তালা — একসাথে দুই অনুরোধে ২১টা ধরন বা একই কোডে unique ভেঙে ৫০০ নয় (abos-64) */
        return DB::transaction(function () use ($companyId, $name, $links, $data, $by): CustomObject {
            Company::query()->whereKey($companyId)->lockForUpdate()->first();
            /* ⓘ সীমায় কেবল চালু ধরন — অবসরেরগুলো জায়গা ছাড়ে */
            $this->mustBe(CustomObject::query()->where('company_id', $companyId)->where('is_active', true)->count() < self::MAX_OBJECTS, 'At most '.self::MAX_OBJECTS.' kinds of record in use.');

            $code = Str::limit(Str::slug($name, '_'), 30, '') ?: 'object';
            $base = $code;
            for ($i = 2; CustomObject::query()->where('company_id', $companyId)->where('code', $code)->exists(); $i++) {
                $code = $base.'_'.$i;
            }

            return CustomObject::query()->create(['company_id' => $companyId, 'code' => $code, 'name_en' => $name,
                'name_bn' => trim((string) ($data['name_bn'] ?? '')) ?: null, 'links_to' => $links, 'is_active' => true, 'created_by' => $by]);
        });
    }

    /** ধরন অবসরে — সারি থাকে, পড়া যায়; নতুন সারি আর বদল নয় */
    public function retire(CustomObject $object): CustomObject
    {
        $object->is_active = false;
        $object->save();

        return $object;
    }

    /** সারি মোছা — তার নিজস্ব ঘরের মানও (custom_field_values-এ বিদেশি চাবি নেই) */
    public function delete(CustomRecord $record): void
    {
        DB::transaction(function () use ($record): void {
            CustomFieldValue::query()->where('entity', $record->drillSourceType())->where('entity_id', $record->id)->delete();
            $record->delete();
        });
    }

    /** @param array{key?: string, label_en?: string, label_bn?: string, type?: string, options?: string|null, is_required?: bool} $data */
    public function addField(CustomObject $object, array $data): CustomField
    {
        $key = trim((string) ($data['key'] ?? ''));
        $type = (string) ($data['type'] ?? 'text');
        $this->mustBe(preg_match('/^[a-z][a-z0-9_]{0,63}$/', $key) === 1, 'The key is small letters, digits and _ , starting with a letter.');
        $this->mustBe(trim((string) ($data['label_en'] ?? '')) !== '', 'A field needs a name.');
        $this->mustBe(in_array($type, CustomFieldService::TYPES, true), 'Unknown kind of field.');
        $options = array_values(array_filter(array_map('trim', explode(',', (string) ($data['options'] ?? ''))), fn ($o) => $o !== ''));
        $this->mustBe($type !== 'select' || count($options) >= 2, 'A choice needs at least two options, separated by commas.');
        return DB::transaction(function () use ($object, $data, $key, $type, $options): CustomField {
            /* ⛔ ধরনের সারিতে তালা — একসাথে দুই অনুরোধে ৩১টা ঘর বা একই চাবি নয় */
            CustomObject::query()->whereKey($object->id)->lockForUpdate()->first();
            $taken = CustomField::query()->where('company_id', $object->company_id)->where('entity', $object->entity());
            $this->mustBe((clone $taken)->count() < self::MAX_FIELDS, 'At most '.self::MAX_FIELDS.' fields on one kind.');
            $this->mustBe(! (clone $taken)->where('key', $key)->exists(), 'This key is already a field of this kind.');

            return CustomField::query()->create([
            'company_id' => $object->company_id, 'entity' => $object->entity(), 'key' => $key,
            'label_en' => mb_substr(trim((string) $data['label_en']), 0, 120),
            'label_bn' => mb_substr(trim((string) ($data['label_bn'] ?? '')) ?: trim((string) $data['label_en']), 0, 120),
            'type' => $type, 'options' => $type === 'select' ? $options : null,
            'is_required' => (bool) ($data['is_required'] ?? false), 'is_active' => true,
            'sort' => (clone $taken)->count() + 1,
            ]);
        });
    }

    /** ঘর অবসরে — পুরনো মান থাকে, নতুন লেখায় আর আসে না */
    public function retireField(CustomObject $object, int $fieldId): void
    {
        $field = CustomField::query()->where('company_id', $object->company_id)->where('entity', $object->entity())->findOrFail($fieldId);
        $field->is_active = false;
        $field->save();
    }

    /**
     * @param  array{title?: string, customer_id?: int|null, lead_id?: int|null, owner_user_id?: int|null}  $data
     * @param  array<string, mixed>  $custom
     */
    public function write(CustomObject $object, int $branchId, array $data, array $custom, int $by, ?CustomRecord $record = null): CustomRecord
    {
        $this->mustBe((bool) $object->is_active, 'This kind of record is retired.');
        $title = trim((string) ($data['title'] ?? ''));
        $this->mustBe($title !== '' && mb_strlen($title) <= 191, 'A record needs a title (at most 191 letters).');
        $customerId = $object->links_to === 'customer' && ! empty($data['customer_id']) ? (int) $data['customer_id'] : null;
        $leadId = $object->links_to === 'lead' && ! empty($data['lead_id']) ? (int) $data['lead_id'] : null;
        $this->mustBe($customerId === null || Customer::query()->withoutGlobalScopes()->where('company_id', $object->company_id)
            ->where('branch_id', $branchId)->whereKey($customerId)->exists(), 'Pick a customer of this branch.');
        $ownerId = ! empty($data['owner_user_id']) ? (int) $data['owner_user_id'] : null;
        $this->mustBe($ownerId === null || \App\Models\User::query()->whereKey($ownerId)->where('is_active', true)
            ->whereHas('companies', fn ($q) => $q->whereKey($object->company_id))->exists(), 'Give it to an active person of this company.');
        /* ⛔ লিডও সারির শাখারই (১৯ ডিসেম্বর ২০২৬) — অন্য শাখার লিডে জোড়া নয় */
        $this->mustBe($leadId === null || Lead::query()->withoutGlobalScopes()->where('company_id', $object->company_id)
            ->where('branch_id', $branchId)->whereKey($leadId)->exists(), 'Pick a lead of this branch.');

        return DB::transaction(function () use ($object, $branchId, $title, $customerId, $leadId, $data, $custom, $by, $record) {
            $record ??= new CustomRecord(['company_id' => $object->company_id, 'object_id' => $object->id, 'branch_id' => $branchId, 'created_by' => $by]);
            $record->fill(['title' => $title, 'customer_id' => $customerId, 'lead_id' => $leadId,
                'owner_user_id' => ! empty($data['owner_user_id']) ? (int) $data['owner_user_id'] : ($record->owner_user_id ?? $by)]);
            $record->save();
            /* ⓘ নিজস্ব ঘরের ইঞ্জিনই যাচাই করে আর লেখে — ভুল হলে পুরো লেনদেন ফেরে */
            $this->fields->save($record, $custom);

            return $record;
        });
    }

    private function mustBe(bool $ok, string $message): void
    {
        if (! $ok) {
            throw new InvalidArgumentException($message);
        }
    }
}
