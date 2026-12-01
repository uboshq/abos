<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Module\ModuleRegistry;
use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use Tests\TestCase;

/**
 * মাঠের উপরের স্তর (ASM/RSM/DSM) তাদের পুরো ছাঁচ পায় — আর কোনো module.php-তে একই চাবি দুবার নেই।
 *
 * ⛔ যা ঘটেছিল (১৮ নভেম্বর–১ ডিসেম্বর ২০২৬, পুরো-ERP অডিটে ধরা): বিক্রয়ের `role_templates`-এ
 * জমার খবরের জন্য `'ASM' => ['sales.claim.submit']` নিচে আলাদা করে লেখা হয়েছিল। PHP-তে একই চাবি
 * দুবার মানে দ্বিতীয়টা প্রথমটাকে **পুরো মুছে** বসে — তাই নতুন ASM/RSM/DSM রোল কোটেশন, অর্ডার,
 * রিপোর্ট, লক্ষ্য হারিয়ে কেবল জমার খবরের চাবি পেত। কোনো ভুলের বার্তা নেই, নীরবে।
 */
final class TheFieldManagersKeepTheirWholeTemplateTest extends TestCase
{
    public function test_asm_rsm_and_dsm_keep_the_selling_keys_and_the_deposit_report(): void
    {
        $templates = [];

        foreach (app(ModuleRegistry::class)->all() as $module) {
            foreach (['ASM', 'RSM', 'DSM'] as $role) {
                $templates[$role] = array_merge($templates[$role] ?? [], array_values($module->roleTemplates[$role] ?? []));
            }
        }

        foreach (['ASM', 'RSM', 'DSM'] as $role) {
            foreach (['sales.quotation.view', 'sales.order.create', 'sales.report', 'sales.target.view', 'sales.claim.submit'] as $key) {
                $this->assertContains($key, $templates[$role], "⛔ {$role}-এর ছাঁচে {$key} নেই — একই চাবি দুবার লিখে তালিকা মুছে গেছে?");
            }
        }
    }

    public function test_no_module_file_writes_the_same_array_key_twice(): void
    {
        $parser = (new ParserFactory)->createForHostVersion();
        $finder = new NodeFinder;
        // ⓘ module.php আর প্রতিটা মডিউলের ভাষার ফাইল — দুটোই সাদা array, একই ফাঁদ (১ ডিসেম্বর ২০২৬: সেলস ইন্টেলিজেন্সে প্রায় ঘটছিল)
        $files = [...(glob(base_path('app/Modules/*/module.php')) ?: []), ...(glob(base_path('app/Modules/*/Resources/lang/*/*.php')) ?: []), ...(glob(base_path('lang/*/*.php')) ?: [])];
        $this->assertNotEmpty($files, 'প্রস্তুতিটাই ভুল — কোনো module.php পাওয়া যায়নি।');

        $twice = [];
        foreach ($files as $file) {
            $ast = $parser->parse((string) file_get_contents($file)) ?? [];
            foreach ($finder->findInstanceOf($ast, Node\Expr\Array_::class) as $array) {
                $seen = [];
                foreach ($array->items as $item) {
                    if ($item?->key instanceof Node\Scalar\String_) {
                        $key = $item->key->value;
                        if (isset($seen[$key])) {
                            $twice[] = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file).":{$item->getStartLine()} '{$key}'";
                        }
                        $seen[$key] = true;
                    }
                }
            }
        }

        $this->assertSame([], $twice, "⛔ একই চাবি দুবার — PHP প্রথম মানটা নীরবে মুছে দেয়:\n".implode("\n", $twice));
    }
}
