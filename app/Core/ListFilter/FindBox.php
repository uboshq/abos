<?php

declare(strict_types=1);

namespace App\Core\ListFilter;

use App\Core\Support\PhoneInput;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use LogicException;

/**
 * ⭐ সব তালিকায় খোঁজার ঘর — [[Standard::on()]]-এ `find: ['document_no', 'customer']` দিলেই বারে ঘর আসে আর কোয়েরিতে খোঁজা বসে
 *   (মালিক, ২ জানুয়ারি ২০২৭: *"প্রত্যেকটা তালিকাতে, এইগুলো সবগুলো সার্চ দিবা"*)।
 *
 * ⓘ নামটা কলামের (`reason`), বা সম্পর্কের (`customer`, `order.salesOrder`) — সম্পর্কে তার নাম, কোড, মোবাইল আর নম্বরের কলামগুলোতে খোঁজে। তাই কোর
 *   কোনো মডিউলের নাম জানে না।
 * ⓘ ঘর আর খোঁজা এক জায়গায় বসে — ⛔ তাই আঁকা অথচ কিছু-না-খোঁজা ঘর হতে পারে না।
 * ⛔ কলামের নাম কেবল কোড থেকে; যে টাকা বা তথ্য তালিকায় দেখা যায় না তার কলাম দেওয়া যায় না — খুঁজে আন্দাজ করা যেত।
 */
final class FindBox
{
    private const OFFERED = 'list_find.offered';

    /** সম্পর্কের যে কলামগুলোতে খোঁজা হয় — যেগুলো সেই টেবিলে আছে */
    private const NAMES = ['code', 'name', 'name_en', 'name_bn', 'title', 'title_en', 'title_bn', 'display_name', 'phone', 'document_no'];

    /**
     * @param  Builder<covariant Model>  $query
     * @param  list<string>  $find
     */
    public static function offer(Builder $query, array $find): void
    {
        if ($find === []) {
            return;
        }

        request()->attributes->set(self::OFFERED, true);
        $words = trim(PhoneInput::text(request(), 'q'));

        if ($words === '') {
            return;
        }

        $like = '%'.addcslashes($words, '\\%_').'%';
        $model = $query->getModel();

        $query->where(function (Builder $any) use ($find, $model, $like): void {
            foreach ($find as $name) {
                $related = self::relatedBy($model, $name);

                if ($related === null) {
                    $any->orWhere($model->qualifyColumn($name), 'like', $like);

                    continue;
                }

                $columns = array_intersect(self::NAMES, $related->getConnection()->getSchemaBuilder()->getColumnListing($related->getTable()));

                // ⛔ নামের কলাম না থাকলে শর্তটা খালি থাকত, আর সম্পর্ক আছে এমন প্রতিটা সারিই "মিলত"
                if ($columns === []) {
                    throw new LogicException($related->getTable().' — খোঁজার মতো নামের কলাম নেই ('.$name.')');
                }

                $any->orWhereHas($name, fn (Builder $q) => $q->where(function (Builder $in) use ($columns, $related, $like): void {
                    foreach ($columns as $column) {
                        $in->orWhere($related->qualifyColumn($column), 'like', $like);
                    }
                }));
            }
        });
    }

    /** `customer` বা `order.salesOrder`-এর শেষের মডেল; কলামের নাম হলে `null` */
    private static function relatedBy(Model $model, string $path): ?Model
    {
        foreach (explode('.', $path) as $step) {
            if (! method_exists($model, $step)) {
                return null;
            }

            $relation = $model->{$step}();

            if (! $relation instanceof Relation) {
                return null;
            }

            $model = $relation->getRelated();
        }

        return $model;
    }

    /**
     * বারে খোঁজার ঘর আঁকা হবে কি — পাতা নিজে চাইলে, বা এই বারের তালিকা খুঁজতে জানলে।
     *
     * ⓘ ছাঁকনির প্যানেল নেই এমন বার পাতার শিরোনাম, তালিকার নয় — সেখানে ঘর আসে না।
     */
    public static function forBar(bool $own, bool $hasPanel = true): bool
    {
        return $own || $hasPanel && request()->attributes->get(self::OFFERED) === true;
    }
}
