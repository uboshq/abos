<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Core\Platform\Models\PlatformEvent;
use App\Core\Support\PerPage;
use App\Models\Company;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * ⭐ প্ল্যাটফর্ম-কর্মীর কাজের খাতা — আলাদা পর্দা (মালিক, ১৫ ডিসেম্বর ২০২৬: "প্ল্যাটফর্ম কর্মীর কে কি কাজ করলো এটারও হিস্ট্রিটা খুব স্পেশাল ভাবে … আলাদা পর্দা")।
 * ⓘ কে · কোন কোম্পানিতে · কী · আগে → পরে · কারণ · IP/যন্ত্র · কখন; বড় কাজ লাল। খাতা কেবল পড়া — বদলানো বা মোছার কোনো দরজা নেই।
 */
final class PlatformActivityController extends PlatformController
{
    public function index(Request $request): View
    {
        $this->authorizePlatform('view');

        // ⭐ এক-লাইনের বার (১৬ ডিসেম্বর ২০২৬)
        $term = self::term($request);
        $label = fn (string $a): string => __('platform.event.'.$a) === 'platform.event.'.$a ? $a : (string) __('platform.event.'.$a);
        [$q, $filters] = $this->listBar($request,
            fn () => PlatformEvent::query()->with(['user', 'company'])->when($term, fn ($q, $t) => $q->where(fn ($w) => $w->where('reason', 'like', "%{$t}%")
                ->orWhere('before', 'like', "%{$t}%")->orWhere('after', 'like', "%{$t}%")->orWhere('field', 'like', "%{$t}%"))),
            [
                $this->choice('major', __('platform.activity.major'), ['1' => [__('platform.activity.major_only'), fn ($q) => $q->where('major', true)]], 'red'),
                \App\Core\ListFilter\Columns::is('action', __('platform.activity.what'), 'action',
                    PlatformEvent::query()->distinct()->orderBy('action')->pluck('action')->mapWithKeys(fn ($a) => [$a => $label((string) $a)])->all()),
                \App\Core\ListFilter\Columns::is('user_id', __('platform.activity.who'), 'user_id',
                    User::query()->whereIn('id', PlatformEvent::query()->whereNotNull('user_id')->distinct()->pluck('user_id'))->orderBy('name')->pluck('name', 'id')->all()),
                \App\Core\ListFilter\Columns::is('company_id', __('platform.activity.company'), 'company_id',
                    Company::query()->whereIn('id', PlatformEvent::query()->whereNotNull('company_id')->distinct()->pluck('company_id'))->get()->mapWithKeys(fn ($c) => [(string) $c->id => $c->name()])->all()),
                \App\Core\ListFilter\Columns::between(__('platform.activity.when'), 'created_at'),
            ],
            ['newest' => ['id', 'desc'], 'oldest' => ['id', 'asc']],
        );

        return $this->page('activity', [
            'events' => $q->paginate(PerPage::of())->withQueryString(),
            'filters' => $filters,
            'label' => $label,
        ]);
    }
}
