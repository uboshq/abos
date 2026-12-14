<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Sales\Models\CardCharge;
use App\Modules\Sales\Services\CardChargeService;
use App\Modules\Sales\Support\CardTerminalDrivers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

/**
 * ⭐ কাউন্টারের কার্ড মেশিন — অঙ্ক পাঠানো, ফল দেখা, স্লিপ থেকে হাতে, বাতিল ([[CardChargeService]]; মালিক, ১২ ডিসেম্বর ২০২৬)।
 *
 * ⓘ পর্দা পরে (নমুনা পর্দা ১০ মালিকের ok-র পরে); দরজাগুলো এখনই, কারণ মেশিনের সংযোগ-প্রোগ্রাম এগুলোর সাথেই পরীক্ষা হয়।
 */
class CardChargeController extends Controller implements HasMiddleware
{
    public function __construct(private readonly CardChargeService $cards) {}

    public static function middleware(): array
    {
        return [new Middleware('can:sales.pos')];
    }

    public function start(Request $request): JsonResponse
    {
        $data = $request->validate([
            'card_terminal_id' => ['required', 'integer'],
            'amount' => ['required', 'string', 'max:16'],
            'bill_no' => ['required', 'string', 'max:40'],
        ]);

        $charge = $this->cards->start((int) $data['card_terminal_id'], $data['amount'], $data['bill_no'], (int) $request->user()->id);

        return response()->json(['data' => $this->facts($charge)], 201);
    }

    public function show(string $charge): JsonResponse
    {
        return response()->json(['data' => $this->facts($this->find($charge))]);
    }

    public function byHand(Request $request, string $charge): JsonResponse
    {
        $data = $request->validate([
            'approval_code' => ['required', 'string', 'max:12'],
            'card_last4' => ['required', 'string', 'max:4'],
            // ⓘ জোড়া মেশিন চুপ থাকলে ম্যানেজারের PIN ([[CardChargeService::byHand()]])
            'approver_id' => ['nullable', 'integer'],
            'approver_pin' => ['nullable', 'string', 'max:12'],
        ]);

        $done = $this->cards->byHand(
            $this->find($charge), $data['approval_code'], $data['card_last4'], (int) $request->user()->id,
            isset($data['approver_id']) ? (int) $data['approver_id'] : null, $data['approver_pin'] ?? null,
        );

        return response()->json(['data' => $this->facts($done)]);
    }

    public function cancel(Request $request, string $charge): JsonResponse
    {
        return response()->json(['data' => $this->facts($this->cards->cancel($this->find($charge), (int) $request->user()->id))]);
    }

    private function find(string $publicId): CardCharge
    {
        return CardCharge::query()->with('terminal')->where('public_id', $publicId)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function facts(CardCharge $charge): array
    {
        $charge->loadMissing('terminal');

        return [
            'id' => (int) $charge->id,
            'charge' => (string) $charge->public_id,
            'status' => (string) $charge->status,
            'amount' => bcadd((string) $charge->amount, '0', 2),
            'bill_no' => (string) $charge->bill_no,
            'approval_code' => $charge->approval_code,
            'card_last4' => $charge->card_last4,
            'by_hand' => (bool) $charge->by_hand,
            'needs_manager' => $charge->terminal?->driver !== CardTerminalDrivers::MANUAL,
            'by_hand_allowed' => $charge->status === CardCharge::SENT
                && app(CardTerminalDrivers::class)->for((string) $charge->terminal?->driver)->allowsByHand($charge),
        ];
    }
}
