<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * ⭐ বাংলা পর্দায় ভুলের বার্তায় ঘরের নামও বাংলায় (CO, ২০ ডিসেম্বর ২০২৬: অডিটে বিউটির পাতায় ইংরেজি) — মডিউলের `attributes.php`
 *   Laravel-এর `validation.attributes`-এ মেশে ([[ModuleServiceProvider::mergeAttributeNames()]]):
 *
 * - বিউটির ঘর ("capacity") বাংলায়, বার্তার বাকিটা অ্যাপের নিজের বাংলা।
 * - অ্যাপের নিজের নাম ("name") বদলায় না — মডিউল কেবল নতুন নাম যোগ করে।
 * - মূল বার্তাগুলো অক্ষত (চাবি হয়ে দেখায় না)।
 */
final class ABengaliErrorNamesTheFieldInBengaliTest extends TestCase
{
    public function test_a_beauty_field_is_named_in_bengali_and_the_app_names_stay(): void
    {
        app()->setLocale('bn');
        $errors = Validator::make(['capacity' => '', 'name' => ''], ['capacity' => 'required', 'name' => 'required'])->errors();
        $this->assertSame(__('validation.required', ['attribute' => __('beauty::attributes.capacity')]), $errors->first('capacity'));
        $this->assertStringNotContainsString('capacity', $errors->first('capacity'));
        $this->assertSame(__('validation.required', ['attribute' => (require base_path('lang/bn/validation.php'))['attributes']['name']]), $errors->first('name'));
        $this->assertStringNotContainsString('validation.', $errors->first('name'), 'the core messages still load');

        app()->setLocale('en');
        $this->assertStringContainsString(__('beauty::attributes.capacity', [], 'en'), Validator::make(['capacity' => ''], ['capacity' => 'required'])->errors()->first('capacity'));
    }
}
