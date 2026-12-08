<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Security\PasswordResetCodes;
use App\Http\Controllers\Auth\PasswordCodeController;
use App\Models\User;
use App\Notifications\PasswordResetCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\WorksInACompany;
use Tests\TestCase;

/**
 * ⭐ পাসওয়ার্ড ভুলে গেলে — নাম → কোড → নতুন পাসওয়ার্ড, লগইনের একই কার্ডে (মালিকের অনুমোদিত নমুনা, ৭ ডিসেম্বর ২০২৬,
 * পর্দা ৬–৮; [[PasswordCodeController]], [[PasswordResetCodes]])।
 *
 * কোডের চারটা দেয়াল প্রতিটা আলাদা দাবি: ৫ মিনিটে মরে · একবারই চলে · পাঁচ ভুলে মরে · কেবল ছাপ। আর পুরনো লিংকের পথের
 * চারটা সিদ্ধান্ত: নাম থাকুক বা না থাকুক একই উত্তর · বদলের পরে ঢোকানো নয় · পুরনো চাবি সব বাতিল · খাতায় password_reset।
 */
final class AForgottenPasswordComesBackByCodeTest extends TestCase
{
    use WorksInACompany;
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        config(['mail.default' => 'smtp']);

        $this->user = User::factory()->create([
            'email' => 'rahim@abos.test',
            'login_id' => 'rahim',
            'password' => 'Old-password-2026',
            'is_active' => true,
        ]);
        $this->putInACompany($this->user);
        // ⓘ নিষ্ক্রিয়তার মিনিট আগেই বাছা — নইলে লগইনের পরের প্রথম পাতা বাছাইয়ের কার্ড ([[AsksForIdleMinutesOnce]])
        $this->user->forceFill(['idle_minutes' => 30])->save();
    }

    /** চিঠি থেকে কোডটা — পরীক্ষা চিঠিই পড়ে, সার্ভিসের ভিতরে উঁকি দেয় না। */
    private function sentCode(): string
    {
        $code = null;

        Notification::assertSentTo($this->user, PasswordResetCode::class, function (PasswordResetCode $letter) use (&$code): bool {
            $code = $letter->toMail($this->user)->viewData['code'];

            return true;
        });

        return (string) $code;
    }

    private function ask(string $identifier = 'rahim'): void
    {
        $this->post(route('password.code.send'), ['identifier' => $identifier])->assertRedirect(route('password.code'));
    }

    public function test_the_whole_way_back_in_on_one_card(): void
    {
        $this->get(route('password.request'))->assertOk()->assertSee(route('password.code.send'), false);

        $this->ask('rahim');
        $code = $this->sentCode();
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);

        $this->get(route('password.code'))->assertOk()
            ->assertSee(__('auth.card.code_sent_title'))
            ->assertSee(__('auth.reset_code_sent_generic'))
            // ⛔ নাম দিয়ে চাইলে খাতার ইমেইল পর্দায় নেই, ঢেকেও নয়
            ->assertDontSee('@abos.test');

        $this->post(route('password.code.check'), ['code' => $code])->assertRedirect(route('password.code.new'));
        $this->get(route('password.code.new'))->assertOk()->assertSee(__('auth.card.others_out'))
            // ⓘ পাসওয়ার্ড-ম্যানেজারের জন্য লুকানো নাম — যা টাইপ করা হয়েছিল, তা-ই
            ->assertSee('name="username" autocomplete="username" value="rahim"', false);

        $this->post(route('password.code.store'), [
            'password' => 'Brand-new-pass-77',
            'password_confirmation' => 'Brand-new-pass-77',
        ])->assertRedirect(route('login'))->assertSessionHas('password_reset');

        // ⛔ বদলের পরে ঢোকানো নয় — দুই ধাপ এড়ানো যেত
        $this->assertGuest();
        $this->assertTrue(Hash::check('Brand-new-pass-77', $this->user->fresh()->password));
        $this->assertDatabaseHas('audit_trails', ['action' => 'password_reset']);
    }

    public function test_a_stranger_gets_the_same_answer_and_no_letter_goes_out(): void
    {
        $known = $this->post(route('password.code.send'), ['identifier' => 'rahim']);
        $this->flushSession();
        $unknown = $this->post(route('password.code.send'), ['identifier' => 'nobody-at-all']);

        $this->assertSame($known->headers->get('Location'), $unknown->headers->get('Location'));
        $this->get(route('password.code'))->assertOk()->assertSee(__('auth.reset_code_sent_generic'));

        Notification::assertSentTimes(PasswordResetCode::class, 1);

        // ⓘ অচেনা নামে কোনো কোডই মেলে না
        $this->post(route('password.code.check'), ['code' => '123456'])->assertSessionHasErrors('code');
    }

    public function test_a_typed_email_is_shown_back_masked(): void
    {
        $this->ask('rahim@abos.test');

        $this->get(route('password.code'))->assertSee('r•••••@abos.test')->assertDontSee('rahim@abos.test');
    }

    public function test_the_code_dies_after_five_minutes(): void
    {
        $this->ask();
        $code = $this->sentCode();

        $this->travel(PasswordResetCodes::MINUTES)->minutes();
        $this->travel(5)->seconds();

        $this->post(route('password.code.check'), ['code' => $code])->assertSessionHasErrors('code');
        $this->get(route('password.code.new'))->assertRedirect(route('password.request'));
    }

    public function test_the_code_works_only_once(): void
    {
        $this->ask();
        $code = $this->sentCode();

        $this->assertTrue(app(PasswordResetCodes::class)->check($this->user, $code));
        $this->assertFalse(app(PasswordResetCodes::class)->check($this->user, $code), '⛔ একই কোড দ্বিতীয়বার চলল');
    }

    public function test_five_wrong_codes_kill_the_code_even_before_the_right_one(): void
    {
        $this->ask();
        $code = $this->sentCode();
        $wrong = $code === '000000' ? '111111' : '000000';

        for ($i = 0; $i < PasswordResetCodes::MAX_TRIES; $i++) {
            $this->post(route('password.code.check'), ['code' => $wrong])->assertSessionHasErrors('code');
        }

        // ⛔ ষষ্ঠবারে ঠিক কোডও নয় — যাত্রা গোড়ায়
        $this->post(route('password.code.check'), ['code' => $code])->assertRedirect(route('password.request'));
        $this->assertFalse(app(PasswordResetCodes::class)->alive($this->user));
        $this->assertNull(session(PasswordCodeController::JOURNEY));
    }

    public function test_the_code_is_kept_only_as_a_hash(): void
    {
        $code = app(PasswordResetCodes::class)->issue($this->user);
        $entry = cache()->get('login:password-code:'.$this->user->id);

        $this->assertIsArray($entry);
        $this->assertStringNotContainsString((string) $code, serialize($entry));
        $this->assertTrue(Hash::check((string) $code, $entry['hash']));
    }

    public function test_a_second_letter_waits_a_minute(): void
    {
        $this->ask();
        $this->post(route('password.code.again'))->assertRedirect(route('password.code'));
        Notification::assertSentTimes(PasswordResetCode::class, 1);

        $this->travel(PasswordResetCodes::RESEND_SECONDS + 1)->seconds();
        $this->post(route('password.code.again'))->assertRedirect(route('password.code'));
        Notification::assertSentTimes(PasswordResetCode::class, 2);
    }

    public function test_the_current_password_is_refused_as_the_new_one(): void
    {
        $this->ask();
        $this->post(route('password.code.check'), ['code' => $this->sentCode()]);

        $this->post(route('password.code.store'), [
            'password' => 'Old-password-2026',
            'password_confirmation' => 'Old-password-2026',
        ])->assertSessionHasErrors(['password' => __('auth.reset_same_password')]);
    }

    public function test_the_new_password_screen_is_shut_without_a_matched_code(): void
    {
        $this->get(route('password.code.new'))->assertRedirect(route('password.request'));
        $this->post(route('password.code.store'), [
            'password' => 'Brand-new-pass-77',
            'password_confirmation' => 'Brand-new-pass-77',
        ])->assertRedirect(route('password.request'));

        $this->assertTrue(Hash::check('Old-password-2026', $this->user->fresh()->password));
    }

    public function test_no_letter_is_promised_when_mail_goes_nowhere(): void
    {
        config(['mail.default' => 'log']);

        $this->from(route('password.request'))
            ->post(route('password.code.send'), ['identifier' => 'rahim'])
            ->assertSessionHasErrors('identifier');

        Notification::assertNothingSent();
    }
}
