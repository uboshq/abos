<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * ⭐ ঘরে ধরে না এমন সংখ্যা ৫০০ নয়: ফর্মে ফেরত, লেখা থাকে, কারণ বাংলায় (২ জানুয়ারি ২০২৭; Managio, ৩০ ডিসেম্বর ২০২৬)।
 */
final class ANumberTooBigToStoreGoesBackToTheFormTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('web')->match(['get', 'post'], '/_probe/too-big', fn () => DB::select('select 9223372036854775807 + 1'));
        Route::middleware('web')->post('/_probe/broken', fn () => DB::select('select * from no_such_table'));
    }

    public function test_the_form_comes_back_with_what_was_typed_and_the_reason(): void
    {
        $this->from('/login')->post('/_probe/too-big', ['qty' => '99999999999999999999'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['number' => __('core.error.number_too_big')])
            ->assertSessionHasInput('qty', '99999999999999999999');
    }

    public function test_a_page_that_asks_in_json_gets_422_with_the_reason(): void
    {
        $this->postJson('/_probe/too-big')->assertStatus(422)->assertJson(['message' => __('core.error.number_too_big')]);
    }

    public function test_opening_a_page_and_every_other_database_error_stay_500(): void
    {
        $this->get('/_probe/too-big')->assertStatus(500);
        $this->post('/_probe/broken')->assertStatus(500);
    }
}
