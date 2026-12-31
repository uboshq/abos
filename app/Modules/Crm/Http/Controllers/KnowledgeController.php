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
use App\Modules\Crm\Models\KbArticle;
use App\Modules\Crm\Services\Knowledge;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;
use LogicException;

/**
 * CRM C3+ — জ্ঞানভাণ্ডারের পর্দা: খোঁজা, পড়া, লেখা, প্রকাশ, অবসর ([[Knowledge]])।
 *
 * ⛔ crm.kb.view: কেবল প্রকাশিত পড়া; crm.kb.manage: খসড়া দেখা, লেখা, বদল, প্রকাশ, অবসর।
 * ⓘ "গ্রাহকের জন্য" চিহ্নওয়ালা প্রকাশিত লেখা গ্রাহক পোর্টালে দেখেন ([[PortalSupportController]])।
 */
final class KnowledgeController extends Controller implements HasMiddleware
{
    public const STATUSES = ['draft', 'published', 'retired'];

    public function __construct(
        private readonly Knowledge $knowledge,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:crm.kb.view'),
            new Middleware('can:crm.kb.manage', only: ['create', 'store', 'edit', 'update', 'publish', 'retire']),
        ];
    }

    public function index(Request $request): View
    {
        $manage = $request->user()->can('crm.kb.manage');
        $q = trim(PhoneInput::text($request, 'q', ''));

        // ⭐ ABOS-এর তালিকার ছাঁচ (CO ২০ ডিসেম্বর ২০২৬) — অবস্থা প্যানেলে, কেবল যিনি সাজান তাঁর; বাকিরা কেবল প্রকাশিত
        $base = fn () => KbArticle::query()->where('company_id', CompanyContext::id())
            ->when(! $manage, fn ($b) => $b->where('status', 'published'))
            ->when($q !== '', function ($b) use ($q) {
                foreach (array_filter(preg_split('/\s+/u', $q) ?: []) as $word) {
                    $like = '%'.addcslashes($word, '%_\\').'%';
                    $b->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('body', 'like', $like)->orWhere('category', 'like', $like));
                }
            });
        $filters = Columns::set(array_values(array_filter([
            $manage ? Columns::is('status', __('crm::kb.status_label'), 'status', collect(self::STATUSES)->mapWithKeys(fn ($s) => [$s => __('crm::kb.status.'.$s)])->all()) : null,
        ])));
        $query = $base();
        $filters = $filters->plus(Standard::facets($base(), dates: 'created_at', by: 'created_by'));
        $filters->apply($query, $request);
        $articles = ListSort::apply($query->reorder(), $request, ['newest' => ['helpful', 'desc'], 'name_az' => ['title', 'asc'], 'oldest' => ['id', 'asc']])
            ->paginate(PerPage::of())->withQueryString();

        return view('crm::kb.index', ['menu' => $this->menu->forUser($request->user()), 'articles' => $articles,
            'filters' => Panel::of($filters, $base, $request), 'q' => $q, 'canManage' => $manage]);
    }

    public function show(Request $request, int $article): View
    {
        $record = $this->find($request, $article);
        if ($record->status === 'published') {
            $this->knowledge->read($record);
        }

        return view('crm::kb.show', ['menu' => $this->menu->forUser($request->user()), 'article' => $record, 'canManage' => $request->user()->can('crm.kb.manage')]);
    }

    public function create(Request $request): View
    {
        return view('crm::kb.form', ['menu' => $this->menu->forUser($request->user()), 'article' => new KbArticle(['for_customers' => false])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $article = $this->guard(fn () => $this->knowledge->write((int) CompanyContext::id(), $this->data($request), (int) $request->user()->id));

        return redirect()->route('crm.kb.show', $article->id)->with('saved', __('crm::kb.saved'));
    }

    public function edit(Request $request, int $article): View
    {
        return view('crm::kb.form', ['menu' => $this->menu->forUser($request->user()), 'article' => $this->find($request, $article)]);
    }

    public function update(Request $request, int $article): RedirectResponse
    {
        $record = $this->find($request, $article);
        $this->guard(fn () => $this->knowledge->rewrite($record, $this->data($request)));

        return redirect()->route('crm.kb.show', $record->id)->with('saved', __('crm::kb.saved'));
    }

    public function publish(Request $request, int $article): RedirectResponse
    {
        $record = $this->find($request, $article);
        $this->guard(fn () => $this->knowledge->publish($record));

        return back()->with('saved', __('crm::kb.published_now'));
    }

    public function retire(Request $request, int $article): RedirectResponse
    {
        $record = $this->find($request, $article);
        $this->guard(fn () => $this->knowledge->retire($record));

        return back()->with('saved', __('crm::kb.retired_now'));
    }

    /** ⛔ কেবল এই কোম্পানির; দেখার চাবিতে কেবল প্রকাশিত — খসড়া ৪০৪ */
    private function find(Request $request, int $id): KbArticle
    {
        $record = KbArticle::query()->where('company_id', CompanyContext::id())->findOrFail($id);
        abort_if($record->status !== 'published' && ! $request->user()->can('crm.kb.manage'), 404);

        return $record;
    }

    /** @return array{title:string, body:string, category:?string, for_customers:bool} */
    private function data(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:20000'],
            'category' => ['nullable', 'string', 'max:80'],
            'for_customers' => ['nullable', 'boolean'],
        ]);

        return ['title' => $data['title'], 'body' => $data['body'], 'category' => $data['category'] ?? null, 'for_customers' => (bool) ($data['for_customers'] ?? false)];
    }

    private function guard(callable $work): mixed
    {
        try {
            return $work();
        } catch (InvalidArgumentException|LogicException $e) {
            throw ValidationException::withMessages(['title' => $e->getMessage()]);
        }
    }
}
