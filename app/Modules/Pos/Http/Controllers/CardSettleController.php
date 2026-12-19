<?php

declare(strict_types=1);

namespace App\Modules\Pos\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\Money;
use App\Http\Controllers\Controller;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\Pos\Support\CardSettle;
use App\Modules\Sales\Services\CardSettlements;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ কার্ড ও বিকাশের টাকা মেলানো — কাউন্টারের কার্ড/MFS রসিদ clearing থেকে ব্যাংকে (CO, ২১ ডিসেম্বর ২০২৬; মালিকের বিকল্প খ, ১৩ ডিসেম্বর)।
 *
 * ── ধাপ ─────────────────────────────────────────────────────────────
 * ১. পদ্ধতি বাছা — অপেক্ষার সব রসিদ দেখা যায়, সব টিক দেওয়া ([[index()]])।
 * ২. চাইলে ব্যাংক/বিকাশের রিপোর্ট পেস্ট — মেলা রসিদে টিক, না-মেলাগুলো আলাদা ([[compare()]], ইঞ্জিনের [[CardSettlements::match()]])।
 * ৩. ব্যাংকের তারিখ, কাটা ফি — এক settlement কাগজ ([[submit()]], [[CardSettlements::submit()]])।
 * ⓘ সই: ইঞ্জিনের নিয়মই — `sales.card_settlement`-এর ছক বন্ধ থাকলে (Managio-তে সব ছক বন্ধ) কাগজ তখনই খাতায়, ছক চালু থাকলে সইয়ের পরে।
 *   নিজে থেকে অনুমোদন নেই; এই পাতা সইয়ের কোনো নিয়ম বদলায় না।
 * ⛔ কমার্সের কোনো সেবা বা মেনু লাগে না — কমার্স বন্ধ থাকলেও চলে। চাবি `pos.card_settle` (রাউটে)।
 */
final class CardSettleController extends Controller
{
    private const MAX_PASTE = CardSettlements::MAX_LINES;

    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly CardSettlements $settlements,
    ) {}

    public function index(Request $request): View
    {
        $methods = CardSettle::methods();
        $method = $methods->firstWhere('id', (int) $request->query('method')) ?? $methods->first();

        return $this->page($request, $methods, $method, null, [], null);
    }

    public function compare(Request $request): View
    {
        $methods = CardSettle::methods();
        $data = $request->validate([
            'payment_method_id' => ['required', 'integer', Rule::in($methods->pluck('id')->all())],
            'report' => ['required', 'string', 'max:200000'],
        ]);

        $method = $methods->firstWhere('id', (int) $data['payment_method_id']);
        $lines = $this->lines((string) $data['report']);

        return $this->page($request, $methods, $method, $this->settlements->match($method, $lines), $lines, (string) $data['report']);
    }

    public function submit(Request $request): RedirectResponse
    {
        $methods = CardSettle::methods();
        $data = $request->validate([
            'payment_method_id' => ['required', 'integer', Rule::in($methods->pluck('id')->all())],
            'receipts' => ['required', 'array', 'max:'.self::MAX_PASTE],
            'receipts.*' => ['integer'],
            'refunds' => ['nullable', 'array', 'max:'.self::MAX_PASTE],
            'refunds.*' => ['integer'],
            'fee' => ['nullable', 'numeric', 'min:0'],
            'bank_date' => ['required', 'date'],
            'bank_reference' => ['nullable', 'string', 'max:80'],
        ]);

        $method = $methods->firstWhere('id', (int) $data['payment_method_id']);
        $doc = $this->settlements->submit($method, $data['receipts'], Money::round((string) ($data['fee'] ?? '0'), 2),
            (string) $data['bank_date'], $data['bank_reference'] ?? null, $request->user(), $data['refunds'] ?? []);

        $word = $doc->status === \App\Modules\Sales\Models\CardSettlement::POSTED ? 'posted' : 'waiting_sign';

        return redirect()->route('pos.card_settle', ['method' => $method->id])
            ->with('saved', __('pos::card_settle.'.$word, ['no' => $doc->document_no, 'net' => Money::format((string) $doc->net, 2)]));
    }

    /**
     * @param  \Illuminate\Support\Collection<int, PaymentMethod>  $methods
     * @param  array<string, mixed>|null  $result
     * @param  list<array{reference: string, amount: string, date: ?string}>  $lines
     */
    private function page(Request $request, $methods, ?PaymentMethod $method, ?array $result, array $lines, ?string $report): View
    {
        $waiting = $method === null ? collect() : $this->settlements->waitingReceipts($method);
        // ⓘ পেস্ট না করলে সব টিক; করলে কেবল মেলাগুলো
        $checked = $result === null
            ? $waiting->map(fn (array $r) => (int) $r['receipt']->id)->all()
            : array_map(fn (array $r) => (int) $r['receipt']->id, $result['matched']);

        return view('pos::card-settle', [
            'menu' => $this->menu->forUser($request->user()),
            'methods' => $methods->mapWithKeys(fn (PaymentMethod $m) => [$m->id => $m->code.' · '.$m->name()])->all(),
            'method' => $method,
            'waiting' => $waiting,
            'total' => $waiting->reduce(fn (string $sum, array $r) => bcadd($sum, $r['amount'], 4), '0'),
            'refunds' => $method === null ? collect() : $this->settlements->waitingRefunds($method),
            'checked' => $checked,
            'result' => $result,
            'lines' => $lines,
            'report' => $report,
            'signer' => $this->settlements->signer(),
        ]);
    }

    /**
     * ⓘ রিপোর্টের লাইন: "লেনদেনের নম্বর, অঙ্ক[, তারিখ]" — কমা, ট্যাব বা সেমিকোলনে ভাগ; মাথার সারি (অঙ্ক নয়) বাদ।
     *
     * @return list<array{reference: string, amount: string, date: ?string}>
     */
    private function lines(string $report): array
    {
        $out = [];

        foreach (preg_split('/\R/', $report) ?: [] as $row) {
            $cells = array_map('trim', preg_split('/[,\t;]/', $row) ?: []);
            $amount = str_replace(',', '', $cells[1] ?? '');

            if (($cells[0] ?? '') === '' || ! is_numeric($amount)) {
                continue;
            }

            $out[] = ['reference' => mb_substr($cells[0], 0, 80), 'amount' => $amount, 'date' => $cells[2] ?? null];

            if (count($out) >= self::MAX_PASTE) {
                break;
            }
        }

        return $out;
    }
}
