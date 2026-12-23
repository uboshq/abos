<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Models\Company;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ⓘ মাইগ্রেশন-নিরীক্ষা, ২৩ ডিসেম্বর ২০২৬: সহকারীর ঠিকানা কোম্পানির সারি থেকে পুরো ব্যবস্থার সারিতে ওঠে — কাঁচা insert, তাই
 *   Setting-এর HasPublicId চলে না; নতুন সারি public_id ছাড়া বসত (API-তে অদৃশ্য)। ⭐ এখন public_id সহ, আর দ্বিতীয়বার চালালে কিছুই নয়।
 */
final class TheAssistantAddressMovesUpWithItsPublicIdTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'database/migrations/2027_12_23_120000_the_assistant_address_belongs_to_the_whole_system.php';

    public function test_the_whole_system_row_is_born_with_a_public_id_once(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();

        DB::table('settings')->where('key', 'assistant.model_url')->delete();
        DB::table('settings')->insert(['company_id' => $company->id, 'module' => 'assistant', 'key' => 'assistant.model_url',
            'type' => 'string', 'value' => 'http://127.0.0.1:11434', 'group' => 'model', 'created_at' => now(), 'updated_at' => now()]);

        (require base_path(self::MIGRATION))->up();
        (require base_path(self::MIGRATION))->up();

        $rows = DB::table('settings')->whereNull('company_id')->where('key', 'assistant.model_url')->get();
        $this->assertCount(1, $rows, '⛔ দ্বিতীয়বার চালাতে আরেকটা সারি');
        $this->assertSame('http://127.0.0.1:11434', $rows[0]->value);
        $this->assertNotEmpty($rows[0]->public_id, '⛔ পুরো ব্যবস্থার সারি public_id ছাড়া');
    }
}
