<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Module\ModuleRegistry;
use App\Models\CustomField;
use App\Models\CustomFieldValue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * নিজস্ব ঘর — কোম্পানির নিজের যোগ করা তথ্য।
 *
 * ── কেন এটা কোরে ────────────────────────────────────────────────────
 * প্রতিটা মডিউলে আলাদা করে লিখলে ছয় জায়গায় একই কোড থাকত, আর যাচাইয়ের
 * ভুলটা যেকোনো একটাতে থেকে যেত। কোন জিনিসে নিজস্ব ঘর বসানো যায় সেটা
 * মডিউল নিজে ঘোষণা করে (module.php → custom_fields), তাই কোর কোনো
 * মডিউলের নাম জানে না।
 */
class CustomFieldService
{
    /** পাঁচটা ধরন — তার বেশি নয়, কারণ প্রতিটা নতুন ধরন মানে প্রতিটা পর্দা আবার দেখা। */
    public const TYPES = ['text', 'number', 'date', 'boolean', 'select'];

    public function __construct(
        private readonly ModuleRegistry $modules,
    ) {}

    /**
     * যেসব জিনিসে নিজস্ব ঘর বসানো যায় — মডিউলদের ঘোষণা থেকে।
     *
     * @return array<string, string> entity => মডিউলের নাম
     */
    public function entities(): array
    {
        $entities = [];

        foreach ($this->modules->all() as $module) {
            foreach ($module->customFields as $entity) {
                $entities[$entity] = $module->label();
            }
        }

        return $entities;
    }

    /**
     * একটা জিনিসের সচল ঘরগুলো — ক্রম অনুযায়ী।
     *
     * @return Collection<int, CustomField>
     */
    public function fieldsFor(string $entity): Collection
    {
        return CustomField::query()
            ->where('entity', $entity)
            ->where('is_active', true)
            ->orderBy('sort')
            ->orderBy('id')
            ->get();
    }

    /**
     * একটা রেকর্ডের মানগুলো — চাবি => মান।
     *
     * @return array<string, string|null>
     */
    public function valuesFor(Model $record): array
    {
        $entity = $this->entityOf($record);

        return CustomFieldValue::query()
            ->where('entity', $entity)
            ->where('entity_id', $record->getKey())
            ->with('field')
            ->get()
            ->mapWithKeys(fn (CustomFieldValue $value) => [$value->field?->key => $value->value])
            ->filter(fn ($value, $key) => $key !== null)
            ->all();
    }

    /**
     * রেকর্ডের নিজস্ব ঘরগুলো সংরক্ষণ।
     *
     * @param  array<string, mixed>  $input  চাবি => মান
     */
    public function save(Model $record, array $input): void
    {
        $entity = $this->entityOf($record);
        $fields = $this->fieldsFor($entity);

        if ($fields->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($record, $entity, $fields, $input) {
            foreach ($fields as $field) {
                $value = $this->clean($field, $input[$field->key] ?? null);

                /*
                 * খালি মান মানে সারিটাই থাকবে না।
                 *
                 * খালি লেখা জমা রাখলে "কোন ঘরগুলো ভরা হয়েছে" প্রশ্নের
                 * উত্তরে খালি সারিও গোনা হত, আর রিপোর্টে ফাঁকা ঘরও
                 * "আছে" দেখাত।
                 */
                if ($value === null) {
                    CustomFieldValue::query()
                        ->where('custom_field_id', $field->id)
                        ->where('entity_id', $record->getKey())
                        ->delete();

                    continue;
                }

                CustomFieldValue::query()->updateOrCreate(
                    [
                        'custom_field_id' => $field->id,
                        'entity_id' => $record->getKey(),
                    ],
                    [
                        'company_id' => $record->getAttribute('company_id'),
                        'entity' => $entity,
                        'value' => $value,
                    ],
                );
            }
        });
    }

    /**
     * একটা মান — যাচাই করে, সংরক্ষণের রূপে।
     */
    /**
     * ⭐ CRM ষষ্ঠ তালিকা ৪৯ — লেখার আগে যাচাই (রেকর্ড তৈরির আগে), যাতে ভুল ঘরে রেকর্ড অর্ধেক না বসে। ভুলে ValidationException।
     *
     * @param  array<string, mixed>  $input
     */
    public function check(string $entity, array $input): void
    {
        foreach ($this->fieldsFor($entity) as $field) {
            $this->clean($field, $input[$field->key] ?? null);
        }
    }

    /**
     * ⭐ ৪৯ — তালিকার ছাঁকনি: নিজস্ব ঘরের মান ধরে। লেখা = ভিতরে আছে, বাকিগুলো = হুবহু; খালি ঘর ছাঁকে না।
     *
     * @param  \Illuminate\Database\Eloquent\Builder<\Illuminate\Database\Eloquent\Model>  $query
     * @param  array<string, mixed>  $input  চাবি => মান
     */
    public function filter(\Illuminate\Database\Eloquent\Builder $query, string $entity, array $input): \Illuminate\Database\Eloquent\Builder
    {
        $table = $query->getModel()->getTable();
        foreach ($this->fieldsFor($entity) as $field) {
            $raw = $input[$field->key] ?? null;
            $value = is_string($raw) ? trim($raw) : null;
            if ($value === null || $value === '') {
                continue;
            }
            $query->whereExists(function ($sub) use ($field, $value, $table): void {
                $sub->selectRaw('1')->from('custom_field_values as cfv')
                    ->where('cfv.custom_field_id', $field->id)
                    ->whereColumn('cfv.entity_id', $table.'.id')
                    ->when($field->type === 'text',
                        fn ($w) => $w->where('cfv.value', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $value).'%'),
                        fn ($w) => $w->where('cfv.value', $value));
            });
        }

        return $query;
    }

    private function clean(CustomField $field, mixed $raw): ?string
    {
        $value = is_string($raw) ? trim($raw) : $raw;

        if ($field->type === 'boolean') {
            // পতাকার ঘরে "খালি" বলে কিছু নেই — হয় হ্যাঁ, নয় না
            return filled($value) && (string) $value !== '0' ? '1' : '0';
        }

        if (blank($value)) {
            if ($field->is_required) {
                throw ValidationException::withMessages([
                    'custom.'.$field->key => __('core.custom_field.required_field', ['label' => $field->label()]),
                ]);
            }

            return null;
        }

        return match ($field->type) {
            'number' => $this->number($field, (string) $value),
            'date' => $this->date($field, (string) $value),
            'select' => $this->choice($field, (string) $value),
            default => (string) $value,
        };
    }

    private function number(CustomField $field, string $value): string
    {
        if (! is_numeric($value)) {
            throw ValidationException::withMessages([
                'custom.'.$field->key => __('core.custom_field.not_a_number', ['label' => $field->label()]),
            ]);
        }

        return $value;
    }

    private function date(CustomField $field, string $value): string
    {
        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'custom.'.$field->key => __('core.custom_field.not_a_date', ['label' => $field->label()]),
            ]);
        }
    }

    /**
     * বাছাইয়ের ঘরে ঘোষিত বিকল্পের বাইরের মান নয়।
     *
     * না দেখলে ঠিকানায় হাতে লিখে যেকোনো মান বসানো যেত, আর তখন
     * রিপোর্টে এমন একটা দল দেখা যেত যেটা কেউ কখনো সংজ্ঞায়িত করেনি।
     */
    private function choice(CustomField $field, string $value): string
    {
        if (! in_array($value, $field->optionList(), true)) {
            throw ValidationException::withMessages([
                'custom.'.$field->key => __('core.custom_field.unknown_choice', ['label' => $field->label()]),
            ]);
        }

        return $value;
    }

    /**
     * রেকর্ডটা কোন জিনিস — drill source-এর নাম।
     */
    /**
     * ⭐ CRM সপ্তম তালিকা ৪ — লিড থেকে গ্রাহক বা সুযোগে যাওয়ার সময় কোম্পানির নিজস্ব ঘর সঙ্গে যায়।
     *
     * ⓘ যায় কেবল সেই ঘর যার চাবি আর ধরন দুই দিকে এক, আর লক্ষ্যে যা এখনো খালি — হাতে লেখা মান কখনো চাপা পড়ে না।
     * লক্ষ্যের ঘর যে মান নেয় না (তালিকায় নেই এমন বাছাই), সেটা চুপচাপ বাদ — রূপান্তর আটকায় না, আগের ঘর লিডেই থাকে।
     *
     * @return list<string> যে চাবিগুলো গেল
     */
    public function carry(Model $from, Model $to): array
    {
        $values = $this->valuesFor($from);

        if ($values === []) {
            return [];
        }

        $sourceTypes = $this->fieldsFor($this->entityOf($from))->pluck('type', 'key')->all();
        $input = $this->valuesFor($to);
        $carried = [];

        foreach ($this->fieldsFor($this->entityOf($to)) as $field) {
            $key = $field->key;

            if (! array_key_exists($key, $values) || ($sourceTypes[$key] ?? null) !== $field->type
                || (($input[$key] ?? null) !== null && $input[$key] !== '')) {
                continue;
            }

            try {
                $this->clean($field, $values[$key]);
            } catch (ValidationException) {
                continue;
            }

            $input[$key] = $values[$key];
            $carried[] = $key;
        }

        if ($carried !== []) {
            $this->save($to, $input);
        }

        return $carried;
    }

    private function entityOf(Model $record): string
    {
        // ⭐ ১৯ ডিসেম্বর ২০২৬ (সার্ভিসের ফাঁক ৬৭) — একই ধরনের রেকর্ডে ভাগে ভাগে ঘর: রেকর্ড নিজেই বলে কোন ভাগ
        //   (যেমন মেরামতের কাজ যন্ত্রের ধরন ধরে, 'svc_job:phone')। না বললে আগের মতো drillSourceType।
        if (method_exists($record, 'customFieldEntity')) {
            return (string) $record->customFieldEntity();
        }

        if (! method_exists($record, 'drillSourceType')) {
            throw ValidationException::withMessages([
                'custom' => __('core.custom_field.unknown_entity'),
            ]);
        }

        // ⓘ উদাহরণ ধরে ডাকা — method_exists কেবল উদাহরণের পদ্ধতি চেনে (পাঁচটা মডেলে drillSourceType আছে, Drillable নাম নেই)
        return (string) $record->drillSourceType();
    }
}
