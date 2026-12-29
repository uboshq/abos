<?php

declare(strict_types=1);

namespace Tests\Feature\Design;

use Tests\TestCase;

/**
 * ⛔ একটা ঘরে ভুল হলে ফর্ম ফিরত, আর বাকি ফাঁকা ঘরে যা লেখা হয়েছিল সব হারাত — প্রায় ৬০০ জায়গায়
 * (নিরীক্ষা ১৮ অক্টোবর, অংশ ৭; ২৯ ডিসেম্বর ২০২৬; [[x-ui.field]])।
 */
final class AFormKeepsWhatWasTypedTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        request()->setLaravelSession(session()->driver());
        session()->flashInput(['note' => 'লেখা ছিল', 'custom' => ['route' => 'R-7'], 'secret' => 'hunter2', 'tags' => ['a'], 'name' => 'টাইপ করা']);
    }

    public function test_an_empty_box_gets_back_what_was_typed(): void
    {
        $this->withViewErrors(['other' => 'ভুল']);

        $this->blade('<x-ui.field name="note" label="নোট" />')->assertSee('value="লেখা ছিল"', false);
        $this->blade('<x-ui.field name="custom[route]" label="রুট" />')->assertSee('value="R-7"', false);
        $this->blade('<x-ui.field name="tags" label="ট্যাগ" />')->assertSee('value=""', false);
    }

    /** ⛔ পাসওয়ার্ড পাতায় ফেরে না; আর মান দেওয়া ঘর নিজের মান রাখে — নাহলে সারি-প্রতি ফর্মে সব সারিতে একজনের লেখা বসত। */
    public function test_a_password_and_a_box_with_its_own_value_are_left_alone(): void
    {
        $this->withViewErrors(['other' => 'ভুল']);

        $this->blade('<x-ui.field name="secret" type="password" label="চাবি" />')->assertDontSee('hunter2');
        $this->blade('<x-ui.field name="name" label="নাম" value="সারির নিজের" />')->assertSee('সারির নিজের')->assertDontSee('টাইপ করা');
        $this->blade('<x-ui.field name="note" label="নোট" readonly />')->assertDontSee('লেখা ছিল');
    }

    /** ⓘ ভুল না থাকলে পুরনো লেখা নয় — অন্য পাতা থেকে ফেরা মানে নতুন ফর্ম। */
    public function test_with_no_error_the_box_starts_empty(): void
    {
        $this->withViewErrors([]);

        $this->blade('<x-ui.field name="note" label="নোট" />')->assertDontSee('লেখা ছিল');
    }
}
