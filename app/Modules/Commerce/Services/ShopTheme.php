<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Engines\Attachment\AttachmentEngine;
use App\Core\Engines\Attachment\AttachmentException;
use App\Models\Attachment;
use App\Modules\Commerce\Models\Storefront;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ গ্যাপ ৭৪ — দোকানের নিজের চেহারা: লোগো, ব্যানার আর মূল রং।
 * ⓘ রং বসে CSS ভেরিয়েবলে (--accent-500/600), nonce-ওয়ালা <style>-এ — inline JS বা style-src ঢিলা নয়।
 * ⛔ রঙের উপরে সাদা লেখা পড়া যেতে হবে: কনট্রাস্ট অন্তত 4.5 (WCAG AA), নাহলে রং নেওয়া হয় না।
 * ⓘ ছবি Attachment-এ (ধরন যাচাই, আকারের সীমা); পুরনোটা নতুন ওঠার পর মুছে যায়।
 */
final class ShopTheme
{
    public const MODULE = 'commerce';

    public const ENTITIES = ['logo' => 'shop_logo', 'banner' => 'shop_banner'];

    public const MAX_BYTES = 4 * 1024 * 1024;

    public const KINDS = ['image/jpeg' => ['jpg', 'jpeg'], 'image/png' => ['png'], 'image/webp' => ['webp']];

    public const MIN_CONTRAST = 4.5;

    public function __construct(private readonly AttachmentEngine $attachments) {}

    public function setAccent(Storefront $shop, ?string $hex): void
    {
        $hex = $hex === null || trim($hex) === '' ? null : strtolower(trim($hex));

        if ($hex !== null) {
            if (preg_match('/^#[0-9a-f]{6}$/', $hex) !== 1) {
                throw ValidationException::withMessages(['theme_accent' => __('commerce::theme.bad_colour')]);
            }
            if (self::contrastWithWhite($hex) < self::MIN_CONTRAST) {
                throw ValidationException::withMessages(['theme_accent' => __('commerce::theme.too_light')]);
            }
        }

        $shop->forceFill(['theme_accent' => $hex])->save();
    }

    public function upload(Storefront $shop, string $kind, UploadedFile $file, ?int $userId): Attachment
    {
        $entity = self::ENTITIES[$kind] ?? abort(404);
        $column = 'theme_'.$kind.'_id';

        return DB::transaction(function () use ($shop, $entity, $column, $file, $userId): Attachment {
            $locked = Storefront::acrossBranches()->whereKey($shop->id)->lockForUpdate()->firstOrFail();
            $old = $locked->{$column};

            try {
                $new = $this->attachments->store(file: $file, module: self::MODULE, entity: $entity, entityId: (int) $shop->id,
                    userId: $userId, maxBytes: self::MAX_BYTES, only: self::KINDS);
            } catch (AttachmentException) {
                throw ValidationException::withMessages([$column === 'theme_logo_id' ? 'logo' : 'banner' => __('commerce::theme.not_a_photo')]);
            }

            $locked->forceFill([$column => $new->id])->save();
            $shop->setAttribute($column, $new->id);

            if ($old !== null && ($previous = Attachment::query()->find($old)) !== null) {
                $this->attachments->delete($previous);
            }

            return $new;
        });
    }

    public function remove(Storefront $shop, string $kind): void
    {
        abort_unless(isset(self::ENTITIES[$kind]), 404);
        $column = 'theme_'.$kind.'_id';

        DB::transaction(function () use ($shop, $column): void {
            $locked = Storefront::acrossBranches()->whereKey($shop->id)->lockForUpdate()->firstOrFail();
            $old = $locked->{$column};
            $locked->forceFill([$column => null])->save();
            $shop->setAttribute($column, null);

            if ($old !== null && ($previous = Attachment::query()->find($old)) !== null) {
                $this->attachments->delete($previous);
            }
        });
    }

    /** ⓘ এই দোকানের, এই ধরনের, চলতি ছবি — অন্য দোকান বা অন্য কিছুর ছবি কখনো নয় */
    public function image(Storefront $shop, string $kind): ?Attachment
    {
        $entity = self::ENTITIES[$kind] ?? null;
        $id = $entity === null ? null : $shop->{'theme_'.$kind.'_id'};

        return $id === null ? null : Attachment::query()->for(self::MODULE, $entity, (int) $shop->id)->current()->whereKey($id)->first();
    }

    /** ⓘ দোকানের পাতার <style>-এ বসার লেখা — কেবল সংখ্যা, বাইরের লেখা নয় */
    public static function css(Storefront $shop): string
    {
        $hex = (string) $shop->theme_accent;
        if (preg_match('/^#[0-9a-f]{6}$/', $hex) !== 1) {
            return '';
        }

        [$r, $g, $b] = self::rgb($hex);
        $dark = fn (int $c): int => (int) round($c * 0.85);

        return sprintf(':root{--accent-500:%d %d %d;--accent-600:%d %d %d;--accent-ink:255 255 255}', $r, $g, $b, $dark($r), $dark($g), $dark($b));
    }

    public static function contrastWithWhite(string $hex): float
    {
        $lum = 0.0;
        foreach (self::rgb($hex) as $i => $c) {
            $s = $c / 255;
            $lin = $s <= 0.03928 ? $s / 12.92 : (($s + 0.055) / 1.055) ** 2.4;
            $lum += [0.2126, 0.7152, 0.0722][$i] * $lin;
        }

        return 1.05 / ($lum + 0.05);
    }

    /** @return array{0:int,1:int,2:int} */
    private static function rgb(string $hex): array
    {
        return [(int) hexdec(substr($hex, 1, 2)), (int) hexdec(substr($hex, 3, 2)), (int) hexdec(substr($hex, 5, 2))];
    }
}
