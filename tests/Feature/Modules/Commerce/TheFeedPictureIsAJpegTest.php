<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Modules\Commerce\Http\Controllers\ProductFeedController;
use Tests\TestCase;

/**
 * ⭐ Facebook ক্যাটালগের `image_link` আর `og:image` — WebP হয়ে জমা ছবি JPEG হয়ে যায়; বাকি ধরন যেমন ছিল (২০ ডিসেম্বর ২০২৬)।
 */
final class TheFeedPictureIsAJpegTest extends TestCase
{
    public function test_a_webp_picture_goes_out_as_a_jpeg(): void
    {
        $image = imagecreatetruecolor(40, 30);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 200, 40, 40));
        ob_start();
        imagewebp($image, null, 80);
        $webp = (string) ob_get_clean();

        [$bytes, $type] = ProductFeedController::forFeeds($webp, 'image/webp');

        $this->assertSame('image/jpeg', $type);
        $this->assertStringStartsWith("\xFF\xD8\xFF", $bytes, '⛔ ফিডের ছবি JPEG নয়');
        $this->assertSame([40, 30], array_slice((array) getimagesizefromstring($bytes), 0, 2));
    }

    public function test_a_jpeg_or_png_goes_out_untouched(): void
    {
        $this->assertSame(['abc', 'image/png'], ProductFeedController::forFeeds('abc', 'image/png'));
        $this->assertSame(['abc', 'image/jpeg'], ProductFeedController::forFeeds('abc', 'image/jpeg'));
    }
}
