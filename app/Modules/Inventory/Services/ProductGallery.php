<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Core\Engines\Attachment\AttachmentEngine;
use App\Models\Attachment;
use App\Modules\Inventory\Models\Product;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ রং ধরে পণ্যের ছবি — 12 Dec 2026, মালিকের "ওকে" দেওয়া নমুনা পর্দা 2গ।
 *
 * ⓘ নতুন কোনো ফাইল-ব্যবস্থা নয়: প্রতিটা ছবি [[AttachmentEngine]]-এর একটা সংযুক্তি, ঠিক [[ProductImageService]]-এর মতো
 *   (`inventory` / `product` / পণ্যের id)। রঙের ছবি = ঐ রং-পণ্যের সংযুক্তি; "সব রঙের" ছবি = মডেলের নিজের।
 *   প্রধান ছবি = পণ্যের `primary_image_id` — তালিকা আর POS যেটা আগে থেকেই দেখায়।
 * ⓘ খোলা হয় সংযুক্তির সাধারণ দরজায় (`attachment.download`) — পণ্য দেখার চাবি লাগে, অন্য কোম্পানির ছবি কখনো নয়।
 *
 * ⛔ নিয়ম সার্ভারে, পাতায় নয়: একটা রঙে সর্বোচ্চ [[MAX_PER_PRODUCT]]টা ছবি, আর প্রতিটা নিজে থেকে ছোট হয়ে [[BUDGET]]-এর মধ্যে
 *   (কাউন্টার ধীর না হয়, দোকানের কর্মীকে ছবি ছোট করার অ্যাপ খুঁজতে না হয়)।
 */
final class ProductGallery
{
    public const MAX_PER_PRODUCT = 8;

    public const BUDGET = 300 * 1024;

    public function __construct(
        private readonly AttachmentEngine $attachments,
        private readonly ProductImageService $images,
    ) {}

    /** একটা পণ্যের ছবি — প্রধানটা আগে, তারপর পুরনো থেকে নতুন @return Collection<int, Attachment> */
    public function of(Product $product): Collection
    {
        $main = $product->primary_image_id;

        return $this->attachments->listFor(ProductImageService::MODULE, ProductImageService::ENTITY, (int) $product->id)
            ->filter(fn (Attachment $a) => str_starts_with((string) $a->mime_type, 'image/'))
            ->sortBy(fn (Attachment $a) => [$a->id === $main ? 0 : 1, $a->id])
            ->values();
    }

    /** কয়টা ছবি — তালিকার ছোট বোতামের সংখ্যা; ছবি নিজে আনা হয় না */
    public function count(Product $product): int
    {
        return $this->of($product)->count();
    }

    /**
     * ছবি যোগ — প্রথমটা নিজে থেকেই প্রধান।
     *
     * ⓘ পুরনো ছবি বদলায় না (`replaces_id` নেই) — গ্যালারিতে পাশাপাশি থাকে।
     */
    public function add(Product $product, UploadedFile $file, ?int $userId = null): Attachment
    {
        if (! $this->images->looksLikeAnImage($file)) {
            throw ValidationException::withMessages(['image' => __('inventory::gallery.not_an_image')]);
        }

        return DB::transaction(function () use ($product, $file, $userId): Attachment {
            // ⓘ পণ্যের সারি ধরে রাখা — দুই জন একসাথে নবমটা তুলতে পারে না
            Product::query()->whereKey($product->id)->lockForUpdate()->first();

            if ($this->count($product) >= self::MAX_PER_PRODUCT) {
                throw ValidationException::withMessages(['image' => __('inventory::gallery.full', ['max' => self::MAX_PER_PRODUCT])]);
            }

            $attachment = $this->attachments->store(
                file: $file,
                module: ProductImageService::MODULE,
                entity: ProductImageService::ENTITY,
                entityId: (int) $product->id,
                userId: $userId,
                maxBytes: ProductImageService::MAX_BYTES,
                imageBudget: self::BUDGET,
            );

            if ($product->primary_image_id === null) {
                $product->forceFill(['primary_image_id' => $attachment->id])->save();
            }

            return $attachment;
        });
    }

    /** প্রধান ছবি বদল — ছবিটা এই পণ্যেরই হতে হবে */
    public function makeMain(Product $product, Attachment $attachment): void
    {
        $this->assertMine($product, $attachment);
        $product->forceFill(['primary_image_id' => $attachment->id])->save();
    }

    /**
     * ছবি সরানো — সংযুক্তির সাধারণ নরম-মোছা; প্রধানটা সরলে পরেরটা প্রধান হয়।
     */
    public function remove(Product $product, Attachment $attachment): void
    {
        $this->assertMine($product, $attachment);

        DB::transaction(function () use ($product, $attachment): void {
            $this->attachments->delete($attachment);

            if ($product->primary_image_id === $attachment->id) {
                $next = $this->of($product)->first();
                $product->forceFill(['primary_image_id' => $next?->id])->save();
            }
        });
    }

    private function assertMine(Product $product, Attachment $attachment): void
    {
        $mine = $attachment->source_module === ProductImageService::MODULE
            && $attachment->source_entity === ProductImageService::ENTITY
            && (int) $attachment->source_entity_id === (int) $product->id;

        if (! $mine) {
            abort(404);
        }
    }
}
