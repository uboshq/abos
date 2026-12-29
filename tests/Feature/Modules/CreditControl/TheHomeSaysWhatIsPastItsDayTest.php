<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\CreditControl;

use App\Core\Support\Money;
use App\Modules\CreditControl\Dashboard\CreditDashboard;
use App\Modules\CreditControl\Dashboard\CreditWidgets;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ হোমের "মেয়াদ পেরোনো পাওনা" — বাকি নিয়ন্ত্রণের পাতার একই অঙ্ক, আর চাপলে একই তালিকা (অডিট C-08, ৩০ ডিসেম্বর ২০২৬)।
 */
final class TheHomeSaysWhatIsPastItsDayTest extends TestCase
{
    use CreditControlKit;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootCreditCompany();
    }

    public function test_it_is_the_credit_desks_own_figure_and_opens_its_list(): void
    {
        $before = CreditDashboard::overdue();

        $c = $this->customer('CD-HOME', '500000');
        $this->bill($c, 'HOME-LATE', '7000', 12);
        $this->bill($c, 'HOME-NOTYET', '5000', -10);

        $overdue = CreditDashboard::overdue();
        $this->assertSame(0, bccomp(bcsub($overdue, $before, 4), '7000', 4), '⛔ মেয়াদ না পেরোনো বিলও গোনা হয়েছে, বা পেরোনোটা বাদ: '.$overdue);
        $this->assertSame(0, bccomp($overdue, CreditDashboard::figures()['totals']['overdue'], 4), '⛔ হোম আর বাকির পাতা দুই কথা বলছে।');

        [$card] = CreditWidgets::widgets();
        $this->assertSame(Money::format($overdue), $card->value);
        $this->assertSame('warn', $card->tone);
        $this->assertSame('todo', $card->group);
        $this->get($card->href)->assertOk()->assertSee('HOME-LATE');
    }
}
