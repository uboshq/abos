<?php

declare(strict_types=1);

namespace Tests\Feature\Architecture;

use App\Modules\Commerce\Models\FlashSaleUse;
use App\Modules\Crm\Models\SiteView;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * ⭐ অডিটের বাইরে রাখা "কেবল যোগ হওয়া" খাতা সত্যিই বদলায় না — কথাটা কেবল [[EveryChangeableRowRemembersWhoChangedItTest]]-এর কারণের
 * লেখায় ছিল, কোডে নয় (CO, ২০ ডিসেম্বর ২০২৬)।
 *
 * ⓘ দুই পাহারা: মডেলের `updating` তালা (সারি ধরে বদল থামে), আর কোডে কোথাও কোয়েরি দিয়ে ঢালাও `update(` নেই — ঢালাও বদল মডেলের
 * ঘটনা ডাকে না, তাই সেটা লেখা ধরে দেখা।
 * ⓘ [[FlashSaleUse]]-এর একমাত্র বদল: অর্ডার বাতিলে একবার `released_at` ([[FlashSales::release()]])। [[SiteView]] কখনো বদলায় না,
 * কেবল মোছে (ব্যক্তিগত তথ্য)।
 */
final class AnAppendOnlyLogCannotBeRewrittenTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<class-string<Model>> */
    private const LOGS = [FlashSaleUse::class, SiteView::class];

    public function test_a_page_view_cannot_be_changed(): void
    {
        $view = $this->existing(new SiteView, ['path' => '/a', 'title' => 'A', 'at' => now()]);
        $view->path = '/b';

        $this->expectException(LogicException::class);
        $view->save();
    }

    public function test_a_flash_sale_use_cannot_change_its_quantity(): void
    {
        $use = $this->existing(new FlashSaleUse, ['qty' => '2.0000', 'released_at' => null]);
        $use->qty = '5';

        $this->expectException(LogicException::class);
        $use->save();
    }

    public function test_a_released_flash_sale_use_cannot_be_held_again(): void
    {
        $use = $this->existing(new FlashSaleUse, ['qty' => '2.0000', 'released_at' => now()->subHour()]);
        $use->released_at = null;

        $this->expectException(LogicException::class);
        $use->save();
    }

    public function test_a_flash_sale_use_is_released_once_and_that_is_allowed(): void
    {
        $use = $this->existing(new FlashSaleUse, ['qty' => '2.0000', 'released_at' => null]);
        $use->forceFill(['released_at' => now()]);

        // ⓘ সারিটা টেবিলে নেই, তাই UPDATE কিছুই ছোঁয় না — দেখার কথা কেবল তালা খোলা থাকে কি না
        $this->assertTrue($use->save(), '⛔ বাতিলের একমাত্র বৈধ বদলটাই আটকে গেল — FlashSales::release() ভাঙত।');
    }

    public function test_no_code_rewrites_these_logs_in_bulk(): void
    {
        $offenders = [];
        $looked = 0;

        foreach ((new Finder)->files()->in(base_path('app'))->name('*.php') as $file) {
            $src = (string) file_get_contents($file->getPathname());
            $looked++;

            foreach (self::LOGS as $class) {
                $short = class_basename($class);

                foreach (explode(';', $src) as $statement) {
                    if (preg_match('/\b'.$short.'::(?:query|where|withoutGlobalScopes|acrossBranches)\b/', $statement)
                        && preg_match('/->(?:update|increment|decrement|upsert)\s*\(/', $statement)) {
                        $offenders[] = str_replace('\\', '/', $file->getRelativePathname()).' — '.$short;
                    }
                }
            }
        }

        $this->assertGreaterThan(1000, $looked, 'খোঁজাটাই ভেঙেছে।');
        $this->assertSame([], $offenders, "⛔ কেবল যোগ হওয়া খাতা কোয়েরি দিয়ে ঢালাও বদলানো হচ্ছে — মডেলের তালা এটা দেখে না:\n".implode("\n", $offenders));
    }

    /**
     * টেবিলে থাকা একটা সারির ভান — আসল সারি বানাতে অর্ডার, ক্রেতা, সেলের লাইন সব লাগত; তালাটা সারি ধরে, টেবিল নয়।
     *
     * @template T of Model
     *
     * @param  T  $model
     * @param  array<string, mixed>  $attributes
     * @return T
     */
    private function existing(Model $model, array $attributes): Model
    {
        $model->forceFill(['id' => 999999] + $attributes);
        $model->exists = true;
        $model->syncOriginal();

        return $model;
    }
}
