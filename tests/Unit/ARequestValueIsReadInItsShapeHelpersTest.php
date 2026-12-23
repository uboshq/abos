<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Support\PhoneInput;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * ⭐ ঘরের মাপের পাহারার চার হাত ([[PhoneInput]]; পাহারা [[\Tests\Feature\Architecture\ARequestValueIsReadInItsShapeTest]], ২৪ ডিসেম্বর ২০২৬)।
 *
 * ⓘ যা ধরে: অ্যারে এলে লেখা নয়, default; সাধারণ লেখা আগের `(string)`-এর মতোই; ছাঁচ মেলা অসম্ভব দিন null; PHP যে সময় পড়তে
 *   পারে না তাও null — Carbon-এ পৌঁছানোর আগেই।
 */
final class ARequestValueIsReadInItsShapeHelpersTest extends TestCase
{
    public function test_a_list_is_never_text_and_plain_text_reads_as_before(): void
    {
        $request = Request::create('/x?q[]=a&n=7&s=tea', 'POST', ['note' => ['x'], 'body' => 'hello', 'qty' => 3]);

        $this->assertSame('', PhoneInput::text($request, 'q'));
        $this->assertSame('all', PhoneInput::text($request, 'q', 'all'));
        $this->assertSame('7', PhoneInput::text($request, 'n'));
        $this->assertSame('tea', PhoneInput::text($request, 's'));
        $this->assertSame('fallback', PhoneInput::text($request, 'missing', 'fallback'));

        $this->assertSame('', PhoneInput::posted($request, 'note'));
        $this->assertSame('hello', PhoneInput::posted($request, 'body'));
        $this->assertSame('3', PhoneInput::posted($request, 'qty'));
        $this->assertSame('tea', PhoneInput::posted($request, 's'), 'a form field reads the address too, as input() does');
    }

    public function test_only_a_real_day_passes_and_only_a_readable_time(): void
    {
        $this->assertSame('2026-12-24', PhoneInput::day('2026-12-24'));
        $this->assertSame('2028-02-29', PhoneInput::day('2028-02-29'));
        foreach (['2026-13-45', '2026-02-30', '2026-12-24 10:00', '24-12-2026', '', null, ['2026-12-24'], 20261224] as $bad) {
            $this->assertNull(PhoneInput::day($bad), 'not a day: '.json_encode($bad));
        }

        foreach (['2026-12-24', '2026-12-24 10:30', '2026-12', 'today', '2026-12-24T10:30:00+06:00'] as $good) {
            $this->assertSame($good, PhoneInput::moment($good));
        }
        foreach (['abc', '2026-13-45', '', '   ', null, ['2026-12-24'], str_repeat('9', 80)] as $bad) {
            $this->assertNull(PhoneInput::moment($bad), 'not a time: '.json_encode($bad));
        }
    }
}
