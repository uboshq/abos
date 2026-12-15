<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Core\Platform\Models\PlatformEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ আইনি কাগজ — শর্তাবলি, গোপনীয়তা, DPA, SLA; সংস্করণসহ, কোন কোম্পানি কবে মেনেছে (পরিকল্পনা ধাপ B)।
 * ⛔ কোনো সংস্করণ বদলানো/মোছা যায় না — নতুন সংস্করণ যোগ হয়।
 */
final class PlatformLegalController extends PlatformController
{
    public const KINDS = ['terms', 'privacy', 'dpa', 'sla'];

    public function index(Request $request): View
    {
        $this->authorizePlatform('view');
        // ⭐ এক-লাইনের বার (১৬ ডিসেম্বর ২০২৬)
        $term = self::term($request);
        [$query, $filters] = $this->listBar($request,
            fn () => \App\Core\Platform\Models\PlatformRow::of('platform_documents')->when($term, fn ($q, $t) => $q->where(fn ($w) => $w->where('title', 'like', "%{$t}%")->orWhere('version', 'like', "%{$t}%"))),
            [
                \App\Core\ListFilter\Columns::is('kind', __('platform.legal.kind'), 'kind', collect(self::KINDS)->mapWithKeys(fn ($k) => [$k => __('platform.legal.kinds.'.$k)])->all()),
                \App\Core\ListFilter\Columns::between(__('platform.legal.effective_on'), 'effective_on'),
            ],
            ['newest' => ['effective_on', 'desc'], 'oldest' => ['effective_on', 'asc'], 'name_az' => ['title', 'asc']],
        );
        $docs = $query->paginate(\App\Core\Support\PerPage::of())->withQueryString();
        $accepted = DB::table('platform_document_acceptances')->selectRaw('platform_document_id, count(*) as n')->groupBy('platform_document_id')->pluck('n', 'platform_document_id');

        return $this->page('legal', ['docs' => $docs, 'accepted' => $accepted, 'kinds' => self::KINDS, 'filters' => $filters]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizePlatform('plans');
        $data = $request->validate([
            'kind' => ['required', Rule::in(self::KINDS)],
            'version' => ['required', 'string', 'max:24', Rule::unique('platform_documents')->where('kind', $request->input('kind'))],
            'title' => ['required', 'string', 'max:191'],
            'body' => ['required', 'string', 'max:200000'],
            'effective_on' => ['required', 'date'],
        ]);
        DB::table('platform_documents')->insert($data + ['created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
        PlatformEvent::write($request->user(), null, 'legal', $data['kind'], null, $data['version'].' · '.$data['effective_on']);

        return back()->with('saved', __('platform.legal.saved'));
    }
}
