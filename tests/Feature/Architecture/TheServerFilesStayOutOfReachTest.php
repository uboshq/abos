<?php

declare(strict_types=1);

namespace Tests\Feature\Architecture;

use Tests\TestCase;

/**
 * ⛔ সার্ভারের নিজের ফাইল বাইরে নয় (নিরাপত্তা পরীক্ষা, ২৩ ডিসেম্বর ২০২৬): লাইভে https://…/web.config 200 দিত। public/.htaccess-এ
 *   web.config, .user.ini, .htaccess আর .env* — চারটাই নিষেধ, Apache 2.4 (Require) আর পুরনোর (Deny) দুই ধারাতেই।
 */
final class TheServerFilesStayOutOfReachTest extends TestCase
{
    public function test_the_public_htaccess_refuses_the_server_files(): void
    {
        $htaccess = (string) file_get_contents(public_path('.htaccess'));

        $this->assertStringContainsString('<FilesMatch "^(web\\.config|\\.user\\.ini|\\.htaccess|\\.env.*)$">', $htaccess,
            '⛔ web.config/.user.ini/.htaccess/.env-এর নিষেধ নেই');
        $this->assertStringContainsString('Require all denied', $htaccess);
        $this->assertStringContainsString('Deny from all', $htaccess);

        // ⛔ SVG লোগো সরাসরি খুললেও স্ক্রিপ্ট নয় — [[SafeSvg]]-এর পরে দ্বিতীয় দেয়াল
        $this->assertStringContainsString('<FilesMatch "\\.(svg|svgz)$">', $htaccess);
        $this->assertStringContainsString("default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'; sandbox", $htaccess);
    }
}
