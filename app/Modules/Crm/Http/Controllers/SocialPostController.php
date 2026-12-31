<?php

declare(strict_types=1);

namespace App\Modules\Crm\Http\Controllers;

use App\Core\ListFilter\Columns;
use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Modules\Crm\Models\SocialPost;
use App\Modules\Crm\Services\SocialPosts;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * ফেসবুক পেজের পোস্ট — কর্মীর দিক ([[SocialPosts]]): তালিকা, নতুন, সইয়ে পাঠানো, বাতিল, আবার চেষ্টা; পেজের সংযোগ।
 *
 * ⛔ crm.social.view দেখা; crm.social.manage লেখা-জমা-বাতিল; পেজের আইডি আর টোকেন crm.social.connect-এ।
 * ⛔ টোকেন পর্দায় ফেরত আসে না — কেবল "দেওয়া আছে" দেখায়।
 */
final class SocialPostController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly SocialPosts $posts,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:crm.social.view'),
            new Middleware('can:crm.social.manage', only: ['store', 'submit', 'cancel', 'retry']),
            new Middleware('can:crm.social.connect', only: ['connect', 'check']),
        ];
    }

    public function index(Request $request): View
    {
        $companyId = (int) CompanyContext::id();
        // ⓘ জোড়ার ঘর এক মাধ্যমের — ?network= দিয়ে বাছা (১৯ ডিসেম্বর: LinkedIn, X, Google যোগ)
        $network = array_key_exists(PhoneInput::text($request, 'network'), SocialPosts::NETWORKS) ? PhoneInput::text($request, 'network') : 'facebook';
        $c = $this->posts->settings($companyId, $network);
        // ⭐ ABOS-এর তালিকার ছাঁচ (CO ২০ ডিসেম্বর ২০২৬) — খোঁজা (লেখা), অবস্থা প্যানেলে (গোনাসহ), সাজানো, পাতা
        $list = fn () => $this->scoped()->when(trim(PhoneInput::text($request, 'q')) !== '', fn ($q) => $q->where('message', 'like', '%'.addcslashes(trim(PhoneInput::text($request, 'q')), '%_\\').'%'));
        $filters = Columns::set([
            Columns::is('status', __('crm::social.state'), 'status',
                collect((array) __('crm::social.states'))->all()),
        ]);
        $query = $list();
        $filters = $filters->plus(Standard::facets($list(), dates: 'created_at', branch: 'branch_id', by: 'created_by'));
        $filters->apply($query, $request);

        return view('crm::social.index', [
            'menu' => $this->menu->forUser($request->user()),
            'filters' => Panel::of($filters, $list, $request),
            'posts' => ListSort::apply($query, $request, ['newest' => ['id', 'desc'], 'oldest' => ['id', 'asc']])
                ->paginate(PerPage::of())->withQueryString(),
            'branches' => CompanyContext::branchId() === null
                ? Branch::query()->orderBy('name_en')->get()->mapWithKeys(fn ($b) => [$b->id => $b->name()])->all() : [],
            'canManage' => $request->user()->can('crm.social.manage'),
            'canConnect' => $request->user()->can('crm.social.connect'),
            'ready' => collect(array_keys(SocialPosts::NETWORKS))->contains(fn (string $n) => $this->posts->ready($companyId, $n)),
            'readyOn' => collect(array_keys(SocialPosts::NETWORKS))->mapWithKeys(fn (string $n) => [$n => $this->posts->ready($companyId, $n)])->all(),
            'network' => $network,
            'conn' => [
                'enabled' => (bool) ($c?->enabled),
                'page_id' => (string) ($c?->secret('page_id') ?? ''),
                'has_token' => $c?->secret('token') !== null,
                'page_name' => (string) ($c?->sender_id ?? ''),
                'checked_at' => $c?->last_checked_at,
                'ok' => $c?->last_check_ok,
                'error' => (string) ($c?->last_error ?? ''),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $companyId = (int) CompanyContext::id();
        $data = $request->validate([
            'branch_id' => [CompanyContext::branchId() === null ? 'required' : 'nullable', 'integer',
                Rule::exists('branches', 'id')->where('company_id', $companyId)],
            'network' => ['nullable', Rule::in(array_keys(SocialPosts::NETWORKS))],
            'message' => ['required', 'string', 'max:5000'],
            'link' => ['nullable', 'url:http,https', 'max:500'],
            'publish_at' => ['nullable', 'date'],
            'send' => ['nullable', 'boolean'],
        ]);

        try {
            $post = $this->posts->create($companyId, CompanyContext::branchId() ?? (int) $data['branch_id'], $data, (int) $request->user()->id);

            if ($request->boolean('send')) {
                $this->posts->submit($post, (int) $request->user()->id);
            }
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['message' => $e->getMessage()]);
        }

        return back()->with('saved', __('crm::social.saved'));
    }

    public function submit(Request $request, int $post): RedirectResponse
    {
        return $this->step(fn () => $this->posts->submit($this->scoped()->findOrFail($post), (int) $request->user()->id), 'crm::social.sent');
    }

    public function cancel(int $post): RedirectResponse
    {
        return $this->step(fn () => $this->posts->cancel($this->scoped()->findOrFail($post)), 'crm::social.cancelled');
    }

    public function retry(int $post): RedirectResponse
    {
        return $this->step(fn () => $this->posts->retry($this->scoped()->findOrFail($post)), 'crm::social.queued');
    }

    public function connect(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'network' => ['nullable', Rule::in(array_keys(SocialPosts::NETWORKS))],
            'enabled' => ['nullable', 'boolean'],
            'page_id' => ['nullable', 'string', 'max:80'],
            'token' => ['nullable', 'string', 'max:4000'],
        ]);

        return $this->step(fn () => $this->posts->saveSettings((int) CompanyContext::id(), $request->boolean('enabled'),
            (string) ($data['page_id'] ?? ''), $data['token'] ?? null, (string) ($data['network'] ?? 'facebook')), 'crm::social.conn_saved', 'page_id');
    }

    public function check(Request $request): RedirectResponse
    {
        $network = array_key_exists(PhoneInput::posted($request, 'network'), SocialPosts::NETWORKS) ? PhoneInput::posted($request, 'network') : 'facebook';
        try {
            $ok = $this->posts->check((int) CompanyContext::id(), null, $network);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['page_id' => __('crm::social.conn_first')]);
        }

        return back()->with($ok ? 'saved' : 'failed', __($ok ? 'crm::social.check_ok' : 'crm::social.check_bad'));
    }

    /** @return Builder<SocialPost> */
    private function scoped()
    {
        return SocialPost::query()->when(CompanyContext::branchId() !== null, fn ($q) => $q->where('branch_id', CompanyContext::branchId()));
    }

    private function step(callable $fn, string $done, string $field = 'post'): RedirectResponse
    {
        try {
            $fn();
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }

        return back()->with('saved', __($done));
    }
}
