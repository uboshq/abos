<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Beauty;

use App\Core\Support\CompanyContext;
use App\Models\Attachment;
use App\Models\Company;
use App\Models\User;
use App\Modules\Beauty\Customers\BeautyPersonalData;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\ColourFormula;
use App\Modules\Beauty\Models\CustomerProfile;
use App\Modules\Beauty\Models\Review;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\VisitRecord\BeautyVisitRecordStore;
use App\Core\Engines\VisitRecord\VisitRecordEngine;
use App\Modules\Crm\Services\PersonalData;
use App\Modules\Customer\Models\Customer;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * ⭐ পরিকল্পনা ৪৩ (CO, ১৯ ডিসেম্বর ২০২৬): গ্রাহকের "কী রাখি" ফাইলে বিউটির ভাগ — অ্যালার্জি, ফর্মুলা, ভিজিটের নোট, ছবির তালিকা, রিভিউ;
 *   "মুছে দিন"-এ সেগুলো মোছে (ছবির ফাইলসহ, চিরতরে), বুকিংয়ের দিন-সময় আর অন্য গ্রাহকের তথ্য থাকে ([[BeautyPersonalData]])।
 */
final class AGuestsAllergyFormulaAndPhotosGoInTheFileAndAreForgottenTest extends TestCase
{
    use RefreshDatabase;

    private Customer $me;

    private Customer $other;

    private int $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->branch = (int) $company->defaultBranch()?->id;
        CompanyContext::set($company->id, $this->branch);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        [$this->me, $this->other] = Customer::acrossDealers()->where('company_id', $company->id)->orderBy('id')->take(2)->get()->all();
    }

    /** @return array{0: AppointmentLine, 1: Attachment} */
    private function visit(Customer $who, string $note): array
    {
        $service = Service::query()->forceCreate(['company_id' => CompanyContext::id(), 'code' => 'PD-'.$who->id, 'name_en' => 'Colour', 'duration_min' => 60, 'price' => '1000']);
        $at = Carbon::today()->setTime(10, 0);
        $booking = Appointment::query()->forceCreate([
            'company_id' => CompanyContext::id(), 'branch_id' => $this->branch, 'channel' => 'desk', 'state' => 'completed',
            'customer_id' => $who->id, 'starts_at' => $at, 'ends_at' => $at->copy()->addHour(), 'notes' => 'Desk note '.$note,
        ]);
        $line = AppointmentLine::query()->forceCreate([
            'company_id' => CompanyContext::id(), 'appointment_id' => $booking->id, 'service_id' => $service->id,
            'starts_at' => $at, 'ends_at' => $at->copy()->addHour(), 'price' => '1000', 'after_note' => 'Toner '.$note,
        ]);
        CustomerProfile::query()->forceCreate(['company_id' => CompanyContext::id(), 'customer_id' => $who->id, 'allergies' => 'PPD '.$note, 'preferences' => 'Tea']);
        ColourFormula::query()->forceCreate(['company_id' => CompanyContext::id(), 'customer_id' => $who->id, 'branch_id' => $this->branch,
            'done_on' => $at->toDateString(), 'shades' => '7.1 + 8.0 '.$note]);
        Review::query()->forceCreate(['company_id' => CompanyContext::id(), 'branch_id' => $this->branch, 'customer_id' => $who->id,
            'appointment_id' => $booking->id, 'token_hash' => hash('sha256', 'pd-review-'.$note), 'asked_at' => now(), 'answered_at' => now(), 'rating' => 5, 'comment' => 'Lovely '.$note]);
        Storage::disk('local')->put('pd/'.$who->id.'.jpg', 'face');
        $photo = Attachment::query()->forceCreate([
            'company_id' => CompanyContext::id(), 'source_module' => BeautyVisitRecordStore::MODULE,
            'source_entity' => VisitRecordEngine::entity(VisitRecordEngine::SIDES[0]), 'source_entity_id' => $line->id,
            'original_name' => 'face.jpg', 'stored_path' => 'pd/'.$who->id.'.jpg', 'mime_type' => 'image/jpeg', 'extension' => 'jpg', 'size_bytes' => 4,
        ]);

        return [$line, $photo];
    }

    public function test_the_file_holds_the_beauty_part(): void
    {
        $this->visit($this->me, 'MINE');
        $data = app(PersonalData::class);
        $out = $data->export($data->open($this->me, 'export', 'phone', null, auth()->id()), auth()->id());

        $this->assertSame('PPD MINE', $out['beauty']['profile'][0]['allergies']);
        $this->assertStringContainsString('MINE', $out['beauty']['colour_formulas'][0]['shades']);
        $this->assertSame('Toner MINE', $out['beauty']['visit_notes'][0]['after_note']);
        $this->assertCount(1, $out['beauty']['photos']);
        $this->assertSame('Lovely MINE', $out['beauty']['reviews'][0]['comment']);
    }

    public function test_erasing_forgets_the_beauty_part_and_the_photo_file_and_keeps_the_visit_and_the_other_guest(): void
    {
        [$line, $photo] = $this->visit($this->me, 'MINE');
        [$otherLine, $otherPhoto] = $this->visit($this->other, 'THEIRS');
        $data = app(PersonalData::class);
        $done = $data->erase($data->open($this->me, 'erase', 'phone', null, auth()->id()), auth()->id());

        $this->assertSame(1, $done['beauty.photos']);
        $this->assertNull(CustomerProfile::query()->where('customer_id', $this->me->id)->value('allergies'));
        $this->assertSame(BeautyPersonalData::ERASED, ColourFormula::query()->where('customer_id', $this->me->id)->value('shades'));
        $this->assertNull($line->fresh()->after_note);
        $this->assertNotNull($line->fresh()->starts_at, 'the visit itself stays — it is in the books');
        $this->assertNull(Review::query()->where('customer_id', $this->me->id)->value('comment'));
        $this->assertNull(Attachment::query()->withTrashed()->find($photo->id), 'the face is gone for good');
        $this->assertFalse(Storage::disk('local')->exists('pd/'.$this->me->id.'.jpg'));

        $this->assertSame('PPD THEIRS', CustomerProfile::query()->where('customer_id', $this->other->id)->value('allergies'));
        $this->assertSame('Toner THEIRS', $otherLine->fresh()->after_note);
        $this->assertNotNull(Attachment::query()->find($otherPhoto->id));
        $this->assertTrue(Storage::disk('local')->exists('pd/'.$this->other->id.'.jpg'));
    }
}
