<?php

declare(strict_types=1);

namespace Tests\Feature\Design;

use App\Core\Support\RowErrors;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

/**
 * সারির ভুল কোন ঘরের, পাতা তা জানে (অডিট B-11, ৩০ ডিসেম্বর ২০২৬) — বসানোর কাজ `row-errors.js`-এর, দাবি `row-errors.test.js`-এ।
 */
final class ARowsMistakeIsToldAtTheRowTest extends TestCase
{
    public function test_a_mistake_in_a_row_names_the_field_and_what_was_typed(): void
    {
        $errors = new MessageBag(['lines.1.qty' => ['পরিমাণ দিন'], 'customer_id' => ['গ্রাহক দিন'], 'lines' => ['সারি দিন']]);

        $this->assertSame(
            [['name' => 'lines[1][qty]', 'was' => '0', 'text' => 'পরিমাণ দিন']],
            RowErrors::of($errors, ['lines' => [['qty' => '5'], ['qty' => '0']]]),
        );
    }

    public function test_rows_that_may_be_counted_again_are_left_to_the_box_on_top(): void
    {
        $errors = new MessageBag(['lines.2.qty' => ['পরিমাণ দিন']]);

        $this->assertSame([], RowErrors::of($errors, ['lines' => [0 => ['qty' => '5'], 2 => ['qty' => '0']]]));
        $this->assertSame([], RowErrors::of($errors, []));
    }

    public function test_the_page_carries_the_list_once_and_keeps_the_box(): void
    {
        $this->app['session.store']->flashInput(['lines' => [['qty' => '0']]]);
        $this->app['request']->setLaravelSession($this->app['session.store']);
        $bag = (new ViewErrorBag)->put('default', new MessageBag(['lines.0.qty' => ['পরিমাণ "দিন"']]));

        // ⓘ কম্পোনেন্ট কেবল ভাগ করা `$errors` দেখে — আসল পাতায় ShareErrorsFromSession সেটাই করে
        $this->app['view']->share('errors', $bag);
        $html = Blade::render('<x-ui.errors /><x-ui.errors />');

        $this->assertSame(1, substr_count($html, 'data-row-errors='));
        $this->assertStringContainsString('role="alert"', $html);
        $this->assertSame(1, preg_match('/data-row-errors="([^"]*)"/', $html, $m));
        $this->assertSame('lines[0][qty]', json_decode(html_entity_decode($m[1]), true)[0]['name']);
    }
}
