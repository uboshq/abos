<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Core\Support\PhoneInput;
use App\Core\Support\ViewedBranch;
use App\Modules\Inventory\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * ⛔ নিয়ন্ত্রিত ওষুধ (পণ্যে `rx_required`) প্রেসক্রিপশন ছাড়া বিক্রি হয় না — ফার্মেসি-ধরনের কাউন্টারে, `batch_guard` চালু থাকলে
 *   (Abos CO, ১৮ ডিসেম্বর ২০২৬ — মালিকের অ্যাপোলো তালিকার ১৪)।
 *
 * ⓘ প্রেসক্রিপশন = ডাক্তারের নাম (`rx[doctor]`) **বা** ছবি (`rx_photo`) — ঘরগুলো কাউন্টারের প্রেসক্রিপশন অংশের (তালিকার ১২)।
 * ⓘ দেয়ালটা এখানে, পর্দায় নয়: পর্দা F9 আটকায় সুবিধার জন্য, কিন্তু সরাসরি অনুরোধ পর্দা দেখে না।
 * ⓘ সুইচ বন্ধ বা ফার্মেসি-ধরন না থাকলে কিছুই করে না — অন্য দোকানের আচরণ হুবহু আগের মতো।
 */
final class CounterRx
{
    public function __construct(private readonly CounterFeatures $features) {}

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    public function assertPrescribed(array $lines, Request $request, ?int $tillId = null): void
    {
        if (! $this->features->on('batch_guard', ViewedBranch::one(), $tillId)) {
            return;
        }

        $ids = collect($lines)->pluck('product_id')->filter()->map(fn ($id): int => (int) $id)->unique()->values();

        if ($ids->isEmpty() || $this->hasPrescription($request)) {
            return;
        }

        $controlled = Product::query()->whereIn('id', $ids)->where('rx_required', true)->get();

        if ($controlled->isEmpty()) {
            return;
        }

        throw ValidationException::withMessages([
            'rx' => __('sales::counter.rx_needed_for', ['products' => $controlled->map(fn (Product $p): string => $p->name())->implode(', ')]),
        ]);
    }

    public function hasPrescription(Request $request): bool
    {
        return trim(PhoneInput::posted($request, 'rx.doctor', '')) !== '' || $request->hasFile('rx_photo');
    }
}
