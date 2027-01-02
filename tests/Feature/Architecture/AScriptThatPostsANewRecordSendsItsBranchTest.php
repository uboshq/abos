<?php

declare(strict_types=1);

namespace Tests\Feature\Architecture;

use App\Core\Services\FormBranchPin;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * A script that posts a new record by itself sends the branch stamp (2 Jan 2027).
 *
 * A normal form gets the hidden `_branch` field from `@csrf`. A script does not: "+ New brand" was stopped on live as "a form from
 * an older page" (owner's photo, 31 Dec 2026) while every test was green, because tests run with the grace window open.
 * So every guarded address a screen names outside a form's own `action="…"` is listed here, with who posts it: a plain form
 * ([[FORM]]), or the script - and that script must send `_branch`.
 */
final class AScriptThatPostsANewRecordSendsItsBranchTest extends TestCase
{
    private const FORM = 'form';

    /** @var array<string, string> route => the script that posts it, or a plain form with `@csrf` */
    private const POSTED_BY = [
        'master_data.brand.store' => 'resources/js/components/forms.js',
        'master_data.product_category.store' => 'resources/js/components/forms.js',
        'inventory.product.colours.store' => 'resources/js/counter/purchase-counter.js',
        'inventory.product.photos.store' => 'resources/js/counter/purchase-counter.js',
        'sales.pos.customer.store' => 'resources/js/pos.js',
        // plain forms whose address reaches them through a variable (each read: `<form>` with `@csrf`)
        'beauty.offer.winback' => self::FORM,       // ui.row-actions
        'customer.binding.store' => self::FORM,     // customer::binding.partials.pop
        'sales.lead.store' => self::FORM,
        'sales.opportunity.store' => self::FORM,
    ];

    public function test_every_guarded_address_given_to_a_script_is_listed(): void
    {
        $seen = $this->namedOutsideAForm();
        $new = array_diff_key($seen, self::POSTED_BY);

        $this->assertGreaterThanOrEqual(6, count($seen), 'the reader found too little - it is broken');
        $this->assertSame([], $new, 'A screen names these guarded addresses outside a form. If a script posts them it must send `_branch` '
            .'(resources/js/branch-stamp.js); then list them in POSTED_BY.');
        $this->assertSame([], array_diff_key(self::POSTED_BY, $seen), 'these rows are no longer on any screen - remove them');
    }

    public function test_each_listed_script_sends_the_stamp(): void
    {
        foreach (self::POSTED_BY as $route => $script) {
            if ($script !== self::FORM) {
                $this->assertStringContainsString('_branch', File::get(base_path($script)), $route.': '.$script.' posts without the branch stamp');
            }
        }
    }

    /** @return array<string, list<string>> route => the screens that name it outside `action="…"` */
    private function namedOutsideAForm(): array
    {
        $seen = [];

        foreach ([...glob(app_path('Modules/*/Resources/views')) ?: [], resource_path('views')] as $root) {
            foreach (File::allFiles($root) as $file) {
                $text = $file->getContents();
                preg_match_all("/'([a-z_0-9]+(?:\\.[a-z_0-9]+)+)'/", $text, $found, PREG_OFFSET_CAPTURE);

                foreach ($found[1] as [$route, $at]) {
                    $guarded = (str_ends_with($route, '.store') || in_array($route, FormBranchPin::CREATE_DOORS, true))
                        && ! in_array($route, FormBranchPin::BRANCHLESS, true);

                    $before = substr($text, max(0, $at - 300), min($at, 300));
                    // a permission of the same name (`@can`, `->can`) is not an address
                    $named = preg_match('/\b(?:form)?action="[^"]*$|\bcan(?:any)?\([^)]*$/i', $before) === 1;

                    if ($guarded && ! $named) {
                        $seen[$route][] = $file->getRelativePathname();
                    }
                }
            }
        }

        return $seen;
    }
}
