<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Production;

use Tests\TestCase;

/**
 * ⛔ প্রোডাকশন নিরীক্ষা (CO, ২৩ ডিসেম্বর ২০২৬), ধাপ ৭: জোড়া লাগানো চাবি (`'posting_'.$step`, `'step_'.$step`) সাধারণ ভাষা-পাহারা
 *   ([[BothLanguagesSayTheSameThingTest]]) দেখে না — সহ-পণ্য গ্রহণের খাতার কথা `posting_by_product` দুই ভাষাতেই ছিল না, তাই
 *   ভাউচারের বিবরণে কাঁচা চাবি বসত। এখানে কোড পড়ে প্রতিটা ধাপের চাবি দুই ভাষায় খোঁজা।
 */
final class EveryFactoryStepHasItsWordsTest extends TestCase
{
    public function test_every_posting_and_step_notice_has_words_in_both_languages(): void
    {
        $service = (string) file_get_contents(app_path('Modules/Production/Services/ProductionOrders.php'));
        preg_match_all("/\\\$this->post\\([^;]*?'([a-z_]+)'(?:, '[a-z_]+')?\\);/", $service, $posts);
        preg_match_all("/\\[StandardChart::[A-Z_]+, '([a-z_]+)'\\]/", $service, $parts);
        $keys = [];
        foreach ($posts[1] as $step) {
            $keys[] = 'production::message.posting_'.$step;
        }
        foreach ($parts[1] as $part) {
            $keys[] = 'production::message.posting_close_'.$part;
        }
        $this->assertContains('production::message.posting_by_product', $keys, 'প্রস্তুতিটাই ভুল — খাতার ধাপগুলো পড়া গেল না।');

        $controller = (string) file_get_contents(app_path('Modules/Production/Http/Controllers/ProductionOrderController.php'));
        preg_match_all("/->back\\(\\\$order, '([a-z_]+)'\\)/", $controller, $steps);
        foreach ($steps[1] as $step) {
            $keys[] = 'production::message.step_'.$step;
        }
        $floor = (string) file_get_contents(app_path('Modules/Production/Http/Controllers/ShopFloorController.php'));
        preg_match_all("/->back\\(\\\$center, '([a-z_]+)'/", $floor, $said);
        foreach ($said[1] as $key) {
            $keys[] = 'production::message.'.$key;
        }

        $missing = [];
        foreach (array_unique($keys) as $key) {
            foreach (['bn', 'en'] as $locale) {
                if (! is_string(trans($key, [], $locale)) || trans($key, [], $locale) === $key) {
                    $missing[] = $locale.': '.$key;
                }
            }
        }
        $this->assertSame([], $missing, "⛔ কারখানার ধাপের কথা নেই — খাতায় বা পর্দায় কাঁচা চাবি বসবে:\n".implode("\n", $missing));
    }
}
