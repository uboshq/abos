<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Sales\Models\QrPayment;
use App\Modules\Sales\Services\QrPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

/**
 * ⭐ কাউন্টারের বাংলা QR (ধাপ গ) — বিলের QR খোলা, অবস্থা দেখা, বাতিল ([[QrPaymentService]]; ১২ ডিসেম্বর ২০২৬)।
 *
 * ⓘ পর্দা পরে (নমুনা আর মালিকের ok-র পরে); দরজাগুলো এখনই, কারণ ব্যাংকের সংযোগ এগুলোর সাথেই পরীক্ষা হয়।
 */
class QrPaymentController extends Controller implements HasMiddleware
{
    public function __construct(private readonly QrPaymentService $qr) {}

    public static function middleware(): array
    {
        return [new Middleware('can:sales.pos')];
    }

    public function start(Request $request): JsonResponse
    {
        $data = $request->validate([
            'payment_method_id' => ['required', 'integer'],
            'amount' => ['required', 'string', 'max:16'],
            'bill_no' => ['required', 'string', 'max:25'],
        ]);

        $started = $this->qr->start((int) $data['payment_method_id'], $data['amount'], $data['bill_no'], (int) $request->user()->id);

        return response()->json(['data' => $this->facts($started['payment']) + ['payload' => $started['payload']]], 201);
    }

    public function show(string $payment): JsonResponse
    {
        return response()->json(['data' => $this->facts($this->find($payment))]);
    }

    public function cancel(Request $request, string $payment): JsonResponse
    {
        return response()->json(['data' => $this->facts($this->qr->cancel($this->find($payment), (int) $request->user()->id))]);
    }

    private function find(string $publicId): QrPayment
    {
        return QrPayment::query()->where('public_id', $publicId)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function facts(QrPayment $payment): array
    {
        return [
            'id' => (int) $payment->id,
            'qr' => (string) $payment->public_id,
            // ⓘ মেয়াদ পেরোনো অপেক্ষা পর্দায় "মেয়াদ শেষ" — খাতায় লেখা বদলানোর অপেক্ষা না করে
            'status' => $payment->hasLapsed() ? QrPayment::EXPIRED : (string) $payment->status,
            'amount' => bcadd((string) $payment->amount, '0', 2),
            'bill_no' => (string) $payment->bill_no,
            'bank_ref' => $payment->bank_ref,
            'payer' => $payment->payer_account,
            'expires_at' => $payment->expires_at?->toIso8601String(),
        ];
    }
}
