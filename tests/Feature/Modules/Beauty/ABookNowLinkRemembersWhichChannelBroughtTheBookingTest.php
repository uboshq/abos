<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Models\User;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\BranchProfile;
use App\Modules\Beauty\Models\Brand;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\Shift;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Beauty digital D6: a Book Now link (Facebook, Instagram, Google, WhatsApp, QR, the website widget) is the brand's own page
 * with ?src=; the first known source rides in the session to the booking (web_source); an unknown source is ignored.
 * The owner's Book Now page shows every link, the website line (the widget script, opening its own window) and the counts.
 */
final class ABookNowLinkRemembersWhichChannelBroughtTheBookingTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Service $cut;

    private CarbonImmutable $day;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $this->branch->id);
        app(SettingsService::class)->set('beauty.enabled', true);

        $brand = Brand::query()->forceCreate(['company_id' => $company->id, 'name_en' => 'Glow Studio', 'booking_slug' => 'glow', 'active' => true]);
        $week = array_fill_keys(array_map('strval', range(0, 6)), [['09:00', '18:00']]);
        BranchProfile::query()->forceCreate(['company_id' => $company->id, 'branch_id' => $this->branch->id, 'brand_id' => $brand->id,
            'opens' => json_encode($week), 'booking_lead_min' => 60, 'booking_horizon_days' => 30]);
        $this->cut = Service::query()->forceCreate(['company_id' => $company->id, 'code' => 'CUT', 'name_en' => 'Hair cut', 'duration_min' => 45, 'price' => '1000', 'online_bookable' => true]);
        $pro = Professional::query()->forceCreate(['company_id' => $company->id, 'display_name' => 'Nadia', 'home_branch_id' => $this->branch->id, 'online_visible' => true]);
        $this->day = CarbonImmutable::now('Asia/Dhaka')->addDays(2)->startOfDay();
        Shift::query()->forceCreate(['company_id' => $company->id, 'professional_id' => $pro->id, 'branch_id' => $this->branch->id,
            'date' => $this->day->toDateString(), 'start' => '10:00', 'end' => '16:00']);
    }

    public function test_the_channel_of_the_link_is_written_on_the_booking_once(): void
    {
        // from Facebook; a later link from Instagram in the same visit does not overwrite the first
        $this->get(route('beauty.public.book', ['glow', 'src' => 'facebook']))->assertOk();
        $this->get(route('beauty.public.book', ['glow', 'src' => 'instagram']))->assertOk();
        $first = $this->book('01719800051');
        $this->assertSame('facebook', $first->web_source);

        // the source was used up by that booking: the next one in the same visit has none
        $second = $this->book('01719800052');
        $this->assertNull($second->web_source);

        // an unknown source is ignored
        $this->flushSession();
        $this->get(route('beauty.public.book', ['glow', 'src' => '<script>']))->assertOk();
        $this->assertNull($this->book('01719800053')->web_source);

        // the website widget's own source
        $this->flushSession();
        $this->get(route('beauty.public.book', ['glow', 'src' => 'widget']))->assertOk();
        $this->assertSame('widget', $this->book('01719800054')->web_source);
    }

    public function test_the_owner_sees_every_link_the_website_line_and_the_counts(): void
    {
        $this->get(route('beauty.public.book', ['glow', 'src' => 'google']))->assertOk();
        $this->book('01719800055');

        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($owner)->get(route('beauty.branch.index'))->assertOk()->assertSee('data-book-now-page', false);
        $html = (string) $this->actingAs($owner)->get(route('beauty.book_now'))->assertOk()
            ->assertSee('data-book-now="glow"', false)
            ->assertSee('data-book-now-count="google"', false)
            ->getContent();

        foreach (['facebook', 'instagram', 'google', 'whatsapp', 'qr', 'widget', 'site'] as $src) {
            $this->assertStringContainsString('data-book-now-link="'.$src.'"', $html);
            $this->assertStringContainsString('/book/glow?src='.$src, $html);
        }
        $this->assertStringContainsString('beauty-book-widget.js', $html);
        $this->assertStringContainsString('data-abos-book=&quot;glow&quot;', $html, 'the website line, escaped in the box');

        // the widget opens the brand's own page with the widget source, in a window of its own (never a frame)
        $widget = (string) file_get_contents(public_path('beauty-book-widget.js'));
        $this->assertStringContainsString("'?src=widget'", $widget);
        $this->assertStringContainsString('window.open(', $widget);
        $this->assertStringNotContainsString('iframe', $widget);
    }

    /** Hold the first free time in this visit (earlier bookings took theirs) and prove it by the phone code */
    private function book(string $phone): Appointment
    {
        $html = (string) $this->get(route('beauty.public.book.times', ['glow', $this->branch->public_id, 's' => [$this->cut->public_id], 'day' => $this->day->toDateString()]))->assertOk()->getContent();
        $this->assertGreaterThan(0, preg_match_all('/name="starts" value="([^"]+)"/', $html, $m));
        $this->post(route('beauty.public.book.hold', ['glow', $this->branch->public_id]), [
            's' => [$this->cut->public_id], 'pro' => '', 'starts' => html_entity_decode($m[1][0]), 'name' => 'Sadia', 'phone' => $phone, 'policy' => '1',
        ])->assertRedirect();
        $booking = Appointment::query()->latest('id')->firstOrFail();
        $body = (string) SmsOutbox::query()->where('source', 'beauty_booking_code')->where('source_id', $booking->id)->latest('id')->value('body');
        $this->assertSame(1, preg_match('/(\d{6})/', $body, $c));
        $this->post(route('beauty.public.book.prove', ['glow', $this->branch->public_id, $booking->public_id]), ['code' => $c[1]]);

        return $booking->fresh() ?? $booking;
    }
}
