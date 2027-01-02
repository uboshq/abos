<?php

declare(strict_types=1);

namespace App\Core\ListFilter;

use App\Core\Services\PartyRegistry;
use App\Core\Support\ViewedBranch;
use App\Models\Branch;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * ⭐ প্রতিটা তালিকার সাধারণ ছাঁকনি, এক লাইনে — তারিখ, শাখা, কে করেছেন, চালু/বন্ধ, পক্ষ, আর তালিকার নিজের বাছাই (মালিক,
 *   ৩১ ডিসেম্বর ২০২৬: *"ইন্টারন্যাশনাল স্ট্যান্ডার্ড অনুযায়ী আমার তালিকাতে কি ফিল্টার করা যায় … প্রত্যেকটা তালিকার ফিল্টারগুলো
 *   এইভাবে সাজাও"*)।
 *
 * ── কীভাবে ───────────────────────────────────────────────────────────────
 *   যে তালিকার প্যানেল পর্দা আঁকে ([[Facets::panel()]]): কোয়েরিতে `->tap(Standard::on(dates: 'created_at', by: 'created_by'))`।
 *     ছাঁকনি সেখানেই কোয়েরিতে বসে, আর প্যানেল ঘরগুলো নিজে পায় — ⛔ তাই আঁকা অথচ কিছু-না-করা ঘর হতে পারে না।
 *   যে তালিকা গোনাসহ ইঞ্জিনে ([[Panel::of()]]): `Columns::set([..., ...Standard::facets($base(), by: 'created_by')])`।
 *
 * ⓘ "কে করেছেন" আর পক্ষের ঘরে কেবল সেই নাম যা এই তালিকাতেই আছে (শাখা আর দেয়াল মেনে) — বাইরের কারও নাম দেখা যায় না।
 * ⛔ কলামের নাম কেবল কোড থেকে; ঠিকানার লেখা কলাম হয় না।
 */
final class Standard
{
    private const BAG = 'list_filter.standard';

    /** ⓘ এক তালিকায় এর বেশি আলাদা নাম পড়া হয় না — ঘরটা খোঁজার, গোটা খাতা নামানোর নয় */
    public const NAMES_UP_TO = 3000;

    /**
     * @param  list<string>  $of  যার-যার কলাম (`customer_id`, `warehouse_id` …) — নাম আসে মডেলের একই নামের সম্পর্ক থেকে, তাই কোর কোনো মডিউলের নাম জানে না
     * @param  array<string, array{0: string, 1: string, 2: array<int|string, string>|string}>  $picks  চাবি => [নাম, কলাম, মান => নাম, বা অনুবাদের গোড়া] — অবস্থা, ধরন…; গোড়া
     *                                                                                                  দিলে ঘরে কেবল সেই মান যা এই তালিকায় আছে (বাতিল লুকানো তালিকায় "বাতিল" ঘর নেই)
     * @param  ?string  $money  টাকার কলাম — "কত থেকে কত" (মালিক, ২ জানুয়ারি ২০২৭); ⛔ কেবল যে অঙ্ক তালিকাটা নিজেই দেখায়, লুকানো অঙ্ক ছেঁকে আন্দাজ করা যেত
     * @param  list<string>  $find  খোঁজার কলাম বা সম্পর্ক — [[FindBox]]; ⛔ পাতা নিজে `q` পড়লে এটা নয়, দুবার খোঁজা হতো
     * @return Closure(Builder<covariant Model>): Builder<covariant Model>
     */
    public static function on(?string $dates = null, ?string $by = null, ?string $active = null, ?string $branch = null, array $of = [], array $picks = [], ?string $dateLabel = null, ?string $money = null, array $find = []): Closure
    {
        return function (Builder $query) use ($dates, $by, $active, $branch, $of, $picks, $dateLabel, $money, $find): Builder {
            $facets = self::facets($query, $dates, $by, $active, $branch, $of, $picks, $dateLabel, $money);
            (new FilterSet($facets))->apply($query, request());
            request()->attributes->set(self::BAG, [...self::remembered(), ...$facets]);
            HeaderSort::offer($query, $dates, $money);
            FindBox::offer($query, $find);

            return $query;
        };
    }

    /**
     * @param  Builder<covariant Model>  $query  তালিকার কোয়েরি — বদলায় না, কেবল নামগুলো এখান থেকে পড়া
     * @param  list<string>  $of
     * @param  array<string, array{0: string, 1: string, 2: array<int|string, string>|string}>  $picks
     * @return list<Facet>
     */
    public static function facets(Builder $query, ?string $dates = null, ?string $by = null, ?string $active = null, ?string $branch = null, array $of = [], array $picks = [], ?string $dateLabel = null, ?string $money = null): array
    {
        $at = fn (string $column): string => $query->getModel()->qualifyColumn($column);
        $facets = [];

        if ($dates !== null) {
            // ⓘ কাগজের নিজের তারিখ বারেও থাকে; "কবে যোগ হয়েছে" কেবল প্যানেলে
            $facets[] = $dates === 'created_at'
                ? Columns::between($dateLabel ?? __('core.list_filter.created_on'), $at($dates), bar: false)
                : Columns::between($dateLabel ?? __('core.list_filter.date'), $at($dates));
        }
        foreach ($picks as $key => [$label, $column, $options]) {
            $facets[] = is_string($options) ? self::values($query, $key, $label, $at($column), $options) : Columns::is($key, $label, $at($column), $options);
        }
        if ($money !== null) {
            $facets[] = Columns::money($at($money));
        }
        if ($active !== null) {
            $facets[] = self::active($at($active));
        }
        if ($branch !== null) {
            $facets[] = self::branch($at($branch));
        }
        foreach ($of as $column) {
            $name = Str::beforeLast($column, '_id');
            $related = $query->getModel()->{Str::camel($name)}()->getRelated();
            $facets[] = self::names($query, $column, __('core.list_filter.of.'.$name), $at($column), $related, $name);
        }
        if ($by !== null) {
            $facets[] = self::names($query, 'entered_by', __('core.list_filter.entered_by'), $at($by), new User)?->look('pink', '👤');
        }

        return array_values(array_filter($facets));
    }

    /**
     * যে তালিকার সারি কোয়েরি নয়, হিসাব (যেমন কম মজুদ) — কন্ট্রোলার নিজে ছাঁকে, প্যানেল ঘরটা আঁকে।
     */
    public static function offer(?Facet ...$facets): void
    {
        request()->attributes->set(self::BAG, [...self::remembered(), ...array_values(array_filter($facets))]);
    }

    /** @return list<Facet>  এই অনুরোধে [[on()]] যা বসিয়েছে — [[Facets::panel()]] এগুলো পর্দার ঘরের পাশে আঁকে */
    public static function remembered(): array
    {
        return request()->attributes->get(self::BAG, []);
    }

    private static function active(string $column): ChoiceFacet
    {
        return (new ChoiceFacet('is_on', __('core.list_filter.active'), [
            'yes' => ['label' => __('core.list_filter.on'), 'tone' => 'green', 'apply' => fn (Builder $q) => $q->where($column, true)],
            'no' => ['label' => __('core.list_filter.off'), 'tone' => 'slate', 'apply' => fn (Builder $q) => $q->where($column, false)],
        ], multi: false))->look('green', '●');
    }

    /** ⓘ মাথায় একটা শাখা বাছা থাকলে তালিকা এমনিতেই সেই শাখার — ঘরটা তখন নেই; এক শাখার কোম্পানিতেও নেই */
    private static function branch(string $column): ?Facet
    {
        if (ViewedBranch::one() !== null) {
            return null;
        }

        $branches = ViewedBranch::narrow(Branch::query(), 'branches.id')->orderBy('id')->get();

        return $branches->count() > 1
            ? Columns::is('branch_id', __('core.company.branch'), $column, $branches->mapWithKeys(fn (Branch $b) => [(string) $b->id => (string) $b->name()])->all())?->look('blue', '🏬')
            : null;
    }

    /**
     * @param  Builder<covariant Model>  $query
     */
    private static function names(Builder $query, string $key, string $label, string $column, Model $model, string $party = ''): ?Facet
    {
        $ids = array_map(intval(...), self::distinct($query, $column));

        if ($ids === []) {
            return null;
        }

        // ⭐ দোকান আর সরবরাহকারী সবসময় লিখে খোঁজা — নামের পাশে শাখা আর পয়েন্ট, একই নামের দুই দোকান আলাদা চেনা যায়
        // ⛔ ধরনের নাম কোরে লেখা নয় — ঘোষিত পক্ষ ([[PartyRegistry]]) আর যার মডেল নিজে শাখার তালিকা দেয় (কর্মীর দেয় না, তাঁর ঘর আগের মতো)
        $isParty = app(PartyRegistry::class)->knows($party) && method_exists($model, 'scopeInViewedBranch');
        // ⓘ পক্ষের নাম বাছাইয়ের তালিকাতেই আছে — আবার পড়া হয় কেবল যারা সেখানে নেই (বন্ধ দোকান, অন্য শাখার)
        $names = $isParty ? array_map(fn (array $o) => $o['label'], array_intersect_key(Facets::knownParties($party), array_flip($ids))) : [];
        $missing = array_values(array_diff($ids, array_keys($names)));

        if ($missing !== []) {
            $names += $model->newQueryWithoutScopes()->whereKey($missing)->get()
                ->mapWithKeys(fn (Model $m) => [(int) $m->getKey() => self::nameOf($m)])->all();
        }

        asort($names);

        if (! $isParty && count($names) <= Facets::RADIO_UP_TO) {
            return self::choices($key, $label, $column, $names)->look('teal', '◈');
        }

        $rows = $isParty
            ? Facets::partyRows($party, $names)
            : array_map(fn ($id, string $name) => ['id' => (int) $id, 'label' => $name], array_keys($names), $names);

        return (new FieldsFacet($key, $label, [['key' => $key, 'label' => $label, 'type' => 'party', 'options' => $rows]],
            fn (Builder $q, array $v) => $q->where($column, (int) $v[$key]),
            fn (array $v) => $label.': '.($names[$v[$key]] ?? $v[$key])))->look('teal', '◈');
    }

    /**
     * যে মানগুলো তালিকায় আছে, অনুবাদের নামে — অনুবাদ না থাকলে ঘরটা বাদ, কাঁচা চাবি পর্দায় যায় না।
     *
     * @param  Builder<covariant Model>  $query
     */
    private static function values(Builder $query, string $key, string $label, string $column, string $words): ?Facet
    {
        $options = [];

        foreach (self::distinct($query, $column) as $value) {
            $word = __($words.$value);

            if (is_string($word) && $word !== $words.$value) {
                $options[$value] = $word;
            }
        }

        return $options === [] ? null : self::choices($key, $label, $column, $options)->look('violet', '●');
    }

    /**
     * @param  Builder<covariant Model>  $query
     * @return list<string>
     */
    private static function distinct(Builder $query, string $column): array
    {
        return (clone $query)->setEagerLoads([])->reorder()->toBase()->whereNotNull($column)
            ->select($column)->distinct()->limit(self::NAMES_UP_TO)->pluck($column)->map(fn ($v) => (string) $v)->filter(fn (string $v) => $v !== '')->values()->all();
    }

    /**
     * ⓘ গোনা ছাড়া — ত্রিশ জনের পাশে ত্রিশটা COUNT পাতা ধীর করত।
     *
     * @param  array<int|string, string>  $options
     */
    private static function choices(string $key, string $label, string $column, array $options): ChoiceFacet
    {
        $choices = [];

        foreach ($options as $value => $name) {
            $choices[(string) $value] = ['label' => $name, 'apply' => fn (Builder $q) => $q->where($column, (string) $value)];
        }

        return new ChoiceFacet($key, $label, $choices, counted: false);
    }

    private static function nameOf(Model $m): string
    {
        if (method_exists($m, 'name')) {
            return (string) $m->name();
        }

        foreach (['name', 'name_en', 'title', 'code', 'document_no'] as $field) {
            if (filled($m->getAttribute($field))) {
                return (string) $m->getAttribute($field);
            }
        }

        return '#'.$m->getKey();
    }
}
