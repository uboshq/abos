<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Sales\Models\MfsPayment;
use App\Modules\Sales\Services\MfsPaymentService;
use App\Modules\Sales\Support\MfsGatewayDrivers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

/**
 * ⭐ কাউন্টারের MFS চেকআউট — খোলা, অবস্থা দেখা, TrxID হাতে, বাতিল ([[MfsPaymentService]]; ১২ ডিসেম্বর ২০২৬)।
 *
 * ⓘ পর্দা পরে (নমুনা আর মালিকের ok-র পরে); দরজাগুলো এখনই, কারণ প্রদানকারীর সংযোগ এগুলোর সাথেই পরীক্ষা হয়।
 */
class MfsPaymentController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MfsPaymentService $mfs) {}

    public static function middleware(): array
    {
        return [new Middleware('can:sales.pos')];
    }

    public function start(Request $request): JsonResponse
    {
        $data = $request->validate([
            'mfs_gateway_id' => ['required', 'integer'],
            'amount' => ['required', 'string', 'max:16'],
            'bill_no' => ['required', 'string', 'max:40'],
        ]);

        $started = $this->mfs->start((int) $data['mfs_gateway_id'], $data['amount'], $data['bill_no'], (int) $request->user()->id);

        return response()->json(['data' => $this->facts($started['payment']) + ['checkout' => $started['checkout']]], 201);
    }

    public function show(string $payment): JsonResponse
    {
        return response()->json(['data' => $this->facts($this->find($payment))]);
    }

    public function byHand(Request $request, string $payment): JsonResponse
    {
        $data = $request->validate([
            'trx_id' => ['required', 'string', 'max:20'],
            'msisdn' => ['nullable', 'string', 'max:16'],
        ]);

        $done = $this->mfs->byHand($this->find($payment), $data['trx_id'], $data['msisdn'] ?? null, (int) $request->user()->id);

        return response()->json(['data' => $this->facts($done)]);
    }

    public function cancel(Request $request, string $payment): JsonResponse
    {
        return response()->json(['data' => $this->facts($this->mfs->cancel($this->find($payment), (int) $request->user()->id))]);
    }

    private function find(string $publicId): MfsPayment
    {
        return MfsPayment::query()->with('gateway')->where('public_id', $publicId)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function facts(MfsPayment $payment): array
    {
        $payment->loadMissing('gateway');

        return [
            'id' => (int) $payment->id,
            'payment' => (string) $payment->public_id,
            'status' => (string) $payment->status,
            'amount' => bcadd((string) $payment->amount, '0', 2),
            'bill_no' => (string) $payment->bill_no,
            'trx_id' => $payment->provider_trx_id,
            'payer' => $payment->payer_msisdn,
            'by_hand' => (bool) $payment->by_hand,
            'by_hand_allowed' => $payment->status === MfsPayment::PENDING
                && app(MfsGatewayDrivers::class)->for((string) $payment->gateway?->driver)->allowsByHand($payment),
        ];
    }
}
