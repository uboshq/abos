<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Attachment;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Services\ProductGallery;
use App\Modules\Inventory\Services\ProductImageService;
use App\Modules\Inventory\Services\ProductVariants;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * ⭐ ক্রয় কাউন্টারের রঙের ফিতা আর ছবির গ্যালারির দরজা — 12 Dec 2026 (মালিকের "ওকে" দেওয়া নমুনা পর্দা 2 ও 2গ)।
 *
 * ⓘ সব উত্তর JSON — কাউন্টার পাতা না বদলে ডাকে। চাবি পণ্যেরই ([[ProductPolicy]]): দেখা = view, রং যোগ = create,
 *   ছবি বদল = update। কাউন্টারের নিজের চাবি (`pos.purchase`) দিয়ে পণ্য বানানো বা বদলানো যায় না।
 */
final class ProductVariantController extends Controller
{
    public function __construct(
        private readonly ProductVariants $variants,
        private readonly ProductGallery $gallery,
    ) {}

    /** মডেলের রং আর প্রতিটার ছবির সংখ্যা */
    public function colours(Product $product): JsonResponse
    {
        $this->authorize('view', $product);
        $model = $this->variants->modelOf($product);

        return response()->json([
            'model' => $this->row($model),
            'colours' => $this->variants->colours($model)->map(fn (Product $v) => $this->row($v))->values(),
        ]);
    }

    public function addColour(Request $request, Product $product): JsonResponse
    {
        $this->authorize('create', Product::class);
        $data = $request->validate([
            'label' => ['required', 'string', 'max:'.ProductVariants::MAX_LABEL],
            'swatch' => ['nullable', 'string', 'max:7'],
        ]);

        $colour = $this->variants->addColour($this->variants->modelOf($product), (string) $data['label'], $data['swatch'] ?? null);

        return response()->json(['colour' => $this->row($colour)], 201);
    }

    public function photos(Product $product): JsonResponse
    {
        $this->authorize('view', $product);

        return response()->json([
            'main' => $product->primary_image_id,
            'max' => ProductGallery::MAX_PER_PRODUCT,
            'photos' => $this->gallery->of($product)->map(fn (Attachment $a) => [
                'id' => $a->id,
                'url' => route('attachment.download', $a),
                'kb' => (int) ceil(((int) $a->size_bytes) / 1024),
            ])->values(),
        ]);
    }

    public function addPhoto(Request $request, Product $product): JsonResponse
    {
        $this->authorize('update', $product);
        $request->validate([
            'image' => ['required', 'file', 'mimetypes:'.implode(',', ProductImageService::ALLOWED), 'max:'.(int) (ProductImageService::MAX_BYTES / 1024)],
        ]);

        $a = $this->gallery->add($product, $request->file('image'), $request->user()?->id);

        return response()->json(['id' => $a->id, 'url' => route('attachment.download', $a), 'main' => $product->fresh()?->primary_image_id], 201);
    }

    public function makeMain(Product $product, Attachment $attachment): JsonResponse
    {
        $this->authorize('update', $product);
        $this->gallery->makeMain($product, $attachment);

        return response()->json(['main' => $attachment->id]);
    }

    public function removePhoto(Product $product, Attachment $attachment): JsonResponse
    {
        $this->authorize('update', $product);
        $this->gallery->remove($product, $attachment);

        return response()->json(['main' => $product->fresh()?->primary_image_id]);
    }

    /** @return array<string, mixed> */
    private function row(Product $p): array
    {
        return [
            'id' => $p->id,
            'code' => $p->code,
            'name' => $p->name_bn ?: $p->name_en,
            'label' => $p->variant_label,
            'swatch' => $p->variant_swatch,
            'barcode' => $p->barcode,
            'track_serial' => (bool) $p->getAttribute('track_serial'),
            'photos' => $this->gallery->count($p),
        ];
    }
}
