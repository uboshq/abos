<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Contracts\OnlineGiftCards;
use App\Core\Contracts\OnlineMoneyBooks;
use App\Core\Services\NoOnlineGiftCards;
use App\Core\Services\NoOnlineMoneyBooks;
use App\Modules\Accounts\Services\AccountsOnlineMoneyBooks;
use App\Modules\Commerce\Services\OnlinePayments;
use App\Modules\Commerce\Services\OrderGiftCards;
use App\Modules\Pos\Services\PosOnlineGiftCards;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * ⭐ রিভিউ ৩ (১৯ ডিসেম্বর ২০২৬) — কমার্স হিসাব (Accounts) আর খুচরা বিক্রি (Pos) সরাসরি ছোঁয় না, চুক্তি দিয়ে যায়;
 *    ওগুলো না থাকলে খালি বাস্তবায়ন — খাতা নেই, কার্ড নেই, কমার্স তবু চলে।
 */
final class CommerceReachesBooksAndCardsOnlyThroughContractsTest extends TestCase
{
    public function test_the_modules_bind_the_real_answers(): void
    {
        $this->assertInstanceOf(AccountsOnlineMoneyBooks::class, app(OnlineMoneyBooks::class));
        $this->assertInstanceOf(PosOnlineGiftCards::class, app(OnlineGiftCards::class));
    }

    public function test_without_the_modules_there_are_no_books_and_no_cards(): void
    {
        $this->app->bind(OnlineMoneyBooks::class, NoOnlineMoneyBooks::class);
        $this->app->bind(OnlineGiftCards::class, NoOnlineGiftCards::class);

        $this->assertFalse(app(OnlinePayments::class)->booksAreOn());
        $this->assertFalse(app(OrderGiftCards::class)->isOn());
        $this->assertNull(app(OnlineGiftCards::class)->cardFacts(1));
    }

    public function test_commerce_names_no_accounts_or_pos_class(): void
    {
        $hits = [];

        foreach (File::allFiles(base_path('app/Modules/Commerce')) as $file) {
            if (preg_match('/App\\\\Modules\\\\(Accounts|Pos)\\\\/', (string) preg_replace('#/\*.*?\*/|//[^\n]*#s', '', $file->getContents())) === 1) {
                $hits[] = $file->getRelativePathname();
            }
        }

        $this->assertSame([], $hits);
    }
}
