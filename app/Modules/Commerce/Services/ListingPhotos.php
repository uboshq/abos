<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Engines\Attachment\AttachmentEngine;
use App\Core\Engines\Attachment\AttachmentException;
use App\Models\Attachment;
use App\Modules\Inventory\Models\Product;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ গ্যাপ ১১ — পণ্যের পাতায় একাধিক ছবি (Shopify-র "product media"-র মতো)।
 *
 * ⓘ ছবিগুলো নথি-ইঞ্জিনেই ([[AttachmentEngine]]) — module `commerce`, entity `web_photo`, পণ্যের id; নতুন টেবিল নেই।
 *    প্রধান ছবি (মুখ) থাকে গুদামের পণ্যেই (`primary_image_id`); এগুলো তার পরে, তোলার ক্রমে।
 * ⛔ পণ্যপ্রতি সর্বোচ্চ MAX — পণ্যের সারি তালা দিয়ে গোনা, তাই দুইজন একসাথে তুললেও সীমা পেরোয় না।
 * ⛔ কেবল ছবি (বাইট দেখে, নাম নয়); সরানো = নরম মোছা, ইঞ্জিনের অডিটে কে কখন।
 */
final class ListingPhotos
{
    public const MODULE = 'commerce';

    public const ENTITY = 'web_photo';

    public const MAX = 8;

    public const MAX_BYTES = 8 * 1024 * 1024;

    /** ⓘ বাইট দেখে ধরন => অনুমোদিত এক্সটেনশন */
    public const KINDS = [
        'image/jpeg' => ['jpg', 'jpeg'],
        'image/png' => ['png'],
        'image/webp' => ['webp'],
    ];

    public function __construct(private readonly AttachmentEngine $attachments) {}

    /** @return Collection<int, Attachment> তোলার ক্রমে */
    public function of(int $productId): Collection
    {
        return Attachment::query()->for(self::MODULE, self::ENTITY, $productId)->current()->orderBy('id')->limit(self::MAX)->get();
    }

    /**
     * Gap 78: the first web photo of each product, in one query — the thumbnail of each colour/size option.
     *
     * @param  list<int>  $productIds
     * @return array<int, int> product_id => photo id
     */
    public function firstOf(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        return Attachment::query()->where('source_module', self::MODULE)->where('source_entity', self::ENTITY)->whereIn('source_entity_id', $productIds)
            ->current()->groupBy('source_entity_id')->selectRaw('source_entity_id, MIN(id) as first_id')->pluck('first_id', 'source_entity_id')
            ->mapWithKeys(fn ($id, $pid) => [(int) $pid => (int) $id])->all();
    }

    public function add(Product $product, UploadedFile $file, ?int $userId): Attachment
    {
        return DB::transaction(function () use ($product, $file, $userId): Attachment {
            Product::query()->whereKey($product->id)->lockForUpdate()->first();

            if (Attachment::query()->for(self::MODULE, self::ENTITY, (int) $product->id)->current()->count() >= self::MAX) {
                throw ValidationException::withMessages(['photo' => __('commerce::listing_photos.full', ['n' => self::MAX])]);
            }

            try {
                return $this->attachments->store(
                    file: $file,
                    module: self::MODULE,
                    entity: self::ENTITY,
                    entityId: (int) $product->id,
                    userId: $userId,
                    maxBytes: self::MAX_BYTES,
                    only: self::KINDS,
                );
            } catch (AttachmentException) {
                throw ValidationException::withMessages(['photo' => __('commerce::listing_photos.not_a_photo')]);
            }
        });
    }

    public function remove(Product $product, int $photoId): void
    {
        $photo = Attachment::query()->for(self::MODULE, self::ENTITY, (int) $product->id)->current()->whereKey($photoId)->first();
        abort_if($photo === null, 404);

        $this->attachments->delete($photo);
    }

    /** ⓘ এই পণ্যের একটা ছবি, কেবল ছবির ধরন হলে */
    public function find(int $productId, int $photoId): ?Attachment
    {
        $photo = Attachment::query()->for(self::MODULE, self::ENTITY, $productId)->current()->whereKey($photoId)->first();

        return $photo !== null && isset(self::KINDS[strtolower((string) $photo->mime_type)]) ? $photo : null;
    }
}
