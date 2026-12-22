<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Accounts\Models\CashCount;
use App\Modules\Sales\Models\CounterShift;
use App\Modules\Sales\Services\CounterDesk;
use App\Modules\Sales\Services\ShiftMovements;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ কাউন্টারের চাবি — নমুনার Ctrl+T "টাকা তোলা" আর Ctrl+H "বন্ধ" (মালিকের ok করা নমুনা, ৮ ডিসেম্বর ২০২৬; পর্দা ২-এর চাবির সারি)।
 *
 * ⓘ নিয়ম সবই আগের ধাপের সেবায় ([[ShiftMovements::pickup()]] — সাক্ষীর পিন, ড্রয়ারের চেয়ে বেশি নয়, পাকা কন্ট্রা ভাউচার;
 *   [[CounterDesk::close()]] — নোট ধরে না-দেখে গোনা, Z)। এখানে কেবল পর্দা আর ফর্ম।
 * ⛔ নিজের শিফটেই — অন্যের শিফটে তোলা বা বন্ধ সেবাই আটকায় ([[CounterDesk::assertMine()]])।
 */
final class CounterDeskController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        // ⓘ কাউন্টারের একই চাবি ([[PosController]])
        return [new Middleware('can:sales.pos')];
    }

    public function __construct(
        private readonly CounterDesk $desk,
        private readonly ShiftMovements $movements,
        private readonly MenuBuilder $menu,
    ) {}

    /** Ctrl+T — শিফটের মাঝে ড্রয়ার থেকে সেফে/মূল ক্যাশে, সাক্ষীর পিনে */
    public function pickup(Request $request, CounterShift $shift): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'string', 'max:20'],
            'to_account_id' => ['required', 'integer'],
            'witnessed_by' => ['required', 'integer'],
            'witness_pin' => ['required', 'string', 'regex:/^[0-9]{4,8}$/'],
            'reference' => ['nullable', 'string', 'max:60'],
        ]);

        $this->movements->pickup($shift, (string) $data['amount'], (int) $data['to_account_id'], (int) $data['witnessed_by'],
            (string) $data['witness_pin'], $data['reference'] ?? null);

        return redirect()->route('sales.pos.index', ['counter' => 1])
            ->with('saved', __('sales::counter.picked_up', ['amount' => '৳'.\App\Core\Support\Money::format((string) $data['amount'])]));
    }

    /**
     * ব্যাংকে জমা — ড্রয়ারের নগদ ব্যাংক খাতে, জমা-স্লিপের নম্বর আর সাক্ষীর পিনে ([[ShiftMovements::bankDeposit()]]: অঙ্ক ড্রয়ারে যা থাকার
     * কথা তার বেশি নয়, পাকা কন্ট্রা ভাউচার Dr ব্যাংক / Cr ড্রয়ার)। ⓘ বন্ধ শিফটেও চলে — দিনশেষের টাকা পরদিন সকালে ব্যাংকে যায়।
     * ⛔ নিজের শিফটেই ([[CounterDesk::assertMine()]], সেবার ভেতরে)।
     */
    public function bankDeposit(Request $request, CounterShift $shift): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'string', 'max:20'],
            'to_account_id' => ['required', 'integer'],
            'witnessed_by' => ['required', 'integer'],
            'witness_pin' => ['required', 'string', 'regex:/^[0-9]{4,8}$/'],
            'reference' => ['required', 'string', 'max:60'],
            'narration' => ['nullable', 'string', 'max:200'],
        ]);

        $this->movements->bankDeposit($shift, (string) $data['amount'], (int) $data['to_account_id'], (int) $data['witnessed_by'],
            (string) $data['witness_pin'], (string) $data['reference'], $data['narration'] ?? null);

        // ⓘ Z-এর পরে জমা আসে Z-পাতা থেকে — সেখানেই ফেরে, তালিকায় নতুন সারি আর কমে যাওয়া "বাকি" দেখা যায় (মালিকের ok ১০ ডিসেম্বর ২০২৬)
        $back = $shift->isOpen() ? redirect()->route('sales.pos.index', ['counter' => 1]) : redirect()->route('sales.shift.show', $shift);

        return $back
            ->with('saved', __('sales::counter.deposited', ['amount' => '৳'.\App\Core\Support\Money::format((string) $data['amount'])]));
    }

    /**
     * Ctrl+X — X রিপোর্ট, শিফট বন্ধ না করে ([[CounterDesk::x()]] গোনা বাড়ায়, অডিটে লেখে — তাই POST)।
     *
     * ⛔ না-দেখে গোনা রক্ষা: ক্যাশিয়ার পান কেবল গোনা (বিল কয়টা, কততম X, টাকা তোলার সময় হলো কি না)। নগদ ঢোকা/বেরোনো
     *   আর আশা করা নগদ পান কেবল তত্ত্বাবধায়ক ([[CounterDesk::SUPERVISE]]) — নগদের মোট দেখালে শুরুর টাকা যোগ করে
     *   ক্যাশিয়ার নিজেই "কত থাকার কথা" বের করে ফেলতেন, আর বন্ধের গোনাটা আর অন্ধ থাকত না। (বড় POS-গুলোর "manager X")
     */
    public function x(Request $request, CounterShift $shift): JsonResponse
    {
        return $this->xReport($request, $shift);
    }

    /**
     * Ctrl+D — বিক্রি ছাড়া ড্রয়ার খোলা ("no sale"), আগে খাতায়, তারপর খোলা।
     *
     * ⓘ আন্তর্জাতিক চল (চুরি ঠেকানো): প্রতিটা বিক্রি-ছাড়া খোলা কে, কখন, কেন — শিফটের অডিটে। ড্রয়ার খোলার
     *   যন্ত্র-কমান্ড পর্দা পাঠায় এই উত্তরের পরেই ([[pos.js]] openDrawer) — খাতায় না বসলে খোলে না।
     * ⛔ নিজের খোলা শিফটেই ([[CounterDesk::assertMine()]], [[CounterDesk::assertWritable()]])।
     */
    public function drawer(Request $request, CounterShift $shift): JsonResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:200']]);

        $this->desk->assertMine($shift);
        $this->desk->assertWritable($shift);
        $shift->auditAction('drawer_opened', trim((string) ($data['reason'] ?? '')) ?: __('sales::counter.drawer_no_sale'));

        return response()->json(['ok' => true]);
    }

    private function xReport(Request $request, CounterShift $shift): JsonResponse
    {
        $figures = $this->desk->x($shift);
        $full = (bool) $request->user()?->can(CounterDesk::SUPERVISE);

        return response()->json([
            'since' => $shift->opened_at?->format('d-m-Y H:i'),
            'bills' => (int) $figures['bills'],
            'number' => (int) CounterShift::acrossBranches()->whereKey($shift->id)->value('x_count'),
            'pickup_due' => (bool) $figures['pickup_due'],
            'full' => $full,
            ...($full ? [
                'opening' => (string) $figures['opening'],
                'cash_in' => (string) $figures['cash_in'],
                'cash_out' => (string) $figures['cash_out'],
                'expected' => (string) $figures['expected'],
            ] : []),
        ]);
    }

    /** Ctrl+H — বন্ধের পর্দা: নোট ধরে গোনা, আশা করা অঙ্ক দেখানো হয় না */
    public function closing(Request $request, CounterShift $shift): View|RedirectResponse
    {
        $this->desk->assertMine($shift);

        if (! $shift->isOpen()) {
            return redirect()->route('sales.shift.show', $shift);
        }

        if (! \App\Core\Support\CounterMode::wanted()) {
            return redirect()->route('sales.pos.close', ['shift' => $shift->id, 'counter' => 1]);
        }

        return view('sales::counter.close', [
            'menu' => $this->menu->forUser($request->user()),
            'shift' => $shift,
            'notes' => CashCount::DENOMINATIONS,
        ]);
    }

    public function close(Request $request, CounterShift $shift): RedirectResponse
    {
        $data = $request->validate([
            'notes' => ['required', 'array'],
            'notes.*' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'narration' => ['nullable', 'string', 'max:500'],
        ]);

        $closed = $this->desk->close($shift, $data['notes'], $data['narration'] ?? null);

        // ⓘ Z হয়ে গেছে — এখন পার্থক্যসহ শিফটের পাতা (গোনার পরে দেখানো, আগে নয়)
        return redirect()->route('sales.shift.show', $closed)
            ->with('saved', __('sales::counter.closed', ['till' => $closed->till?->name() ?? '']));
    }
}
