<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\Question;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Services\Questions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ E8 (8 Jan 2028) — প্রশ্নের সারি: অপেক্ষায় আগে; উত্তর দেওয়া বা লুকানো ([[Questions]])। হেডারের শাখার দোকানগুলোরই।
 */
final class QuestionController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu, private readonly Questions $questions) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:commerce.view'),
            new Middleware('can:commerce.question.answer', except: ['index']),
        ];
    }

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in([Question::PENDING, Question::ANSWERED, Question::HIDDEN])],
        ]);

        $rows = Question::query()->with(['customer', ...\App\Modules\Customer\Models\Customer::placeVia('customer'), 'product', 'storefront'])->whereIn('storefront_id', Storefront::viewedIds())
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->orderByRaw("CASE status WHEN 'pending' THEN 0 ELSE 1 END")->latest('id')
            ->tap(fn ($w) => \App\Core\ListFilter\ListDates::narrow($w, $request))
            ->tap(Standard::on(picks: ['status' => [__('core.list_filter.status'), 'status', 'commerce::question.status.']], of: ['customer_id', 'product_id', 'storefront_id'], find: ['body', 'answer', 'customer', 'product']))
            ->paginate(\App\Core\Support\PerPage::of())->withQueryString();

        return view('commerce::question.index', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => $rows,
            'filters' => $filters,
        ]);
    }

    public function decide(Request $request, Question $question): RedirectResponse
    {
        // ⛔ অন্য শাখার দোকানের প্রশ্ন — অস্তিত্বও জানানো হয় না
        abort_unless(Storefront::viewedIds()->whereKey($question->storefront_id)->exists(), 404);

        $data = $request->validate([
            'act' => ['required', Rule::in(['answer', 'hide'])],
            'answer' => ['nullable', 'string', 'max:'.Questions::MAX_ANSWER],
        ]);

        $data['act'] === 'answer'
            ? $this->questions->answer($question, (string) ($data['answer'] ?? ''), (int) $request->user()->id)
            : $this->questions->hide($question, (int) $request->user()->id);

        return back()->with('saved', __('commerce::question.decided.'.$data['act']));
    }
}
