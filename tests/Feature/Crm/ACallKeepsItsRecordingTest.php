<?php

declare(strict_types=1);

namespace Tests\Feature\Crm;

use App\Core\Support\CompanyContext;
use App\Models\Attachment;
use App\Models\Company;
use App\Models\User;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Services\Activities;
use App\Modules\Crm\Services\CallRecordings;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * ⭐ কলের রেকর্ড (CRM ফাঁক-তালিকা "ফোন … রেকর্ড", ১৯ ডিসেম্বর ২০২৬).
 *
 * - শুরুতে বন্ধ; চালু হলেও "গ্রাহককে বলা হয়েছিল" টিক ছাড়া রাখা যায় না; কেবল অডিও।
 * - শোনা যায় ব্রাউজারে (inline, অডিওর ধরন); মোছা মানে সারি আর ফাইল দুটোই।
 * - নিয়মের দিন পেরোলে রাতের ঘড়ি নিজে মোছে।
 */
final class ACallKeepsItsRecordingTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Activity $call;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        $this->call = app(Activities::class)->schedule(['kind' => 'call', 'call_direction' => 'out', 'subject' => 'Price call',
            'owner_user_id' => $this->owner->id, 'customer_id' => Customer::query()->orderBy('id')->value('id'),
            'due_at' => CarbonImmutable::now()->subHour(), 'duration_minutes' => 10], $this->owner->id);
    }

    private function mp3(): UploadedFile
    {
        // ⓘ ID3 মাথা আর একটা MPEG ফ্রেমের শুরু — বাইট থেকে audio/mpeg পড়া যায়
        return UploadedFile::fake()->createWithContent('call.mp3', "ID3\x03\x00\x00\x00\x00\x00\x00".str_repeat("\xFF\xFB\x90\x64".str_repeat("\x00", 413), 8));
    }

    public function test_nothing_is_kept_while_recording_is_off(): void
    {
        $this->assertFalse(app(CallRecordings::class)->on());
        $this->get(route('crm.activity.index'))->assertOk()->assertDontSee('data-call-recording-form', false);
        $this->post(route('crm.activity.recording.keep', $this->call->id), ['recording' => $this->mp3(), 'told' => 1])
            ->assertSessionHasErrors('recording');
        $this->assertSame(0, Attachment::query()->count());
    }

    public function test_a_told_customer_s_call_keeps_its_audio_and_plays_inline(): void
    {
        $this->post(route('crm.activity.recording.rules'), ['on' => 1, 'days' => 30])->assertRedirect();
        $this->assertTrue(app(CallRecordings::class)->on());

        $this->post(route('crm.activity.recording.keep', $this->call->id), ['recording' => $this->mp3()])->assertSessionHasErrors('told');
        $this->post(route('crm.activity.recording.keep', $this->call->id), ['recording' => UploadedFile::fake()->createWithContent('call.mp3', '%PDF-1.4 not audio'), 'told' => 1])
            ->assertSessionHasErrors('recording');
        $this->post(route('crm.activity.recording.keep', $this->call->id), ['recording' => $this->mp3(), 'told' => 1])->assertSessionHasNoErrors();

        $kept = app(CallRecordings::class)->of($this->call);
        $this->assertNotNull($kept);
        $play = $this->get(route('crm.activity.recording.play', $this->call->id))->assertOk();
        $this->assertStringStartsWith('audio/', (string) $play->headers->get('Content-Type'));
        $this->assertStringStartsWith('inline', (string) $play->headers->get('Content-Disposition'));
        $this->get(route('crm.activity.index'))->assertSee('data-call-recording', false);

        $this->post(route('crm.activity.recording.forget', $this->call->id))->assertRedirect();
        $this->assertSame(0, Attachment::withTrashed()->count(), 'deleted for good — not just hidden');
        Storage::disk('local')->assertMissing((string) $kept->stored_path);
        $this->get(route('crm.activity.recording.play', $this->call->id))->assertNotFound();
    }

    public function test_the_night_clock_deletes_recordings_past_their_days(): void
    {
        $recordings = app(CallRecordings::class);
        $recordings->configure(true, 30);
        $kept = $recordings->attach($this->call, $this->mp3(), true, (int) $this->owner->id);

        $this->assertSame(0, $recordings->expire((int) CompanyContext::id(), CarbonImmutable::now()->addDays(29)));
        $this->assertSame(1, $recordings->expire((int) CompanyContext::id(), CarbonImmutable::now()->addDays(31)));
        $this->assertSame(0, Attachment::withTrashed()->whereKey($kept->id)->count());
    }
}
