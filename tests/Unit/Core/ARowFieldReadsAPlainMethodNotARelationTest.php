<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use App\Core\Support\RowField;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;
use PHPUnit\Framework\TestCase;

/**
 * A list cell, a row-menu head, an approval's text and a chat paper card read a field of a row by its name ([[RowField]]).
 *
 * ⛔ Many models keep their shown name in a plain method and have no such column (FreeDeliveryRule::code(), ContentPage::title(),
 *   Bundle::name(), Storefront::name() ... about forty). Eloquent's getAttribute() takes such a method for a relation and throws
 *   "must return a relationship instance" - the demo commerce:demo run found it in the audit (CO, 19-20 Dec 2026).
 * No database - plain models, the way the list component sees them.
 */
final class ARowFieldReadsAPlainMethodNotARelationTest extends TestCase
{
    public function test_eloquent_itself_takes_a_plain_method_for_a_relation(): void
    {
        $this->expectException(LogicException::class);
        (new RowFieldShop(['id' => 7]))->getAttribute('code');
    }

    public function test_a_plain_method_is_called_and_a_column_an_accessor_and_a_relation_read_as_before(): void
    {
        $shop = new RowFieldShop(['id' => 7, 'name' => 'Real name']);

        $this->assertSame('FD-7', RowField::get($shop, 'code'), 'the model\'s own answer for "code"');
        $this->assertSame('Real name', RowField::get($shop, 'name'), 'a real column wins over nothing');
        $this->assertSame('shown', RowField::get($shop, 'shown'), 'an accessor');
        $this->assertNull(RowField::get($shop, 'nothing'));

        $shop->setRelation('parent', new RowFieldShop(['id' => 9, 'name' => 'Up']));
        $this->assertSame('Up', RowField::get($shop, 'parent.name'), 'a loaded relation, then its column');
        $this->assertSame('FD-9', RowField::get($shop, 'parent.code'), 'a loaded relation, then its plain method');
        $this->assertNull(RowField::get(new RowFieldShop(['id' => 3]), 'untyped'), 'a method that does not say what it returns and is no relation gives nothing, not a 500');
        $this->assertNull(RowField::get(new RowFieldShop(['id' => 4]), 'label'), 'a method that needs an argument is never called');
        $this->assertSame(0, RowFieldShop::$labelCalls, 'nothing ran - no write, no side effect');
        $this->assertNull(RowField::get(new RowFieldShop(['id' => 5]), 'settle'), 'a no-argument method that is no name (an action) is never called');
        $this->assertSame(0, RowFieldShop::$settleCalls);

        $this->assertSame(2, RowField::get(['a' => ['b' => 2]], 'a.b'), 'an array row is data_get as before');
    }
}

/**
 * @property int $id
 */
final class RowFieldShop extends Model
{
    protected $guarded = [];

    public function code(): string
    {
        return 'FD-'.$this->id;
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class);
    }

    /** no return type - Eloquent tries it as a relation; RowField answers nothing instead of the 500 */
    public function untyped()
    {
        return 'called';
    }

    public static int $labelCalls = 0;

    /** needs an argument - RowField must not call it */
    public function label(string $locale): string
    {
        self::$labelCalls++;

        return 'label '.$locale;
    }

    public static int $settleCalls = 0;

    /** an action, not a name - RowField must not call it */
    public function settle(): string
    {
        self::$settleCalls++;

        return 'settled';
    }

    public function getShownAttribute(): string
    {
        return 'shown';
    }
}
