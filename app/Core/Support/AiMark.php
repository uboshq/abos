<?php

declare(strict_types=1);

namespace App\Core\Support;

/**
 * ⭐ Copilot's own mark in ABOS's own looks — the two stars (owner, 7 Dec 2026: "সব জায়গায় কমন এই দুইটা তারাই থাকবে, আর
 *   কোনো এর যে আগে ছবিটা ছিল এটা থাকবে না … আমাদের যে রূপ আছে … সবগুলাতেই এই 2টা তারার রূপেই থাকবে, আর বাকিগুলো তাদের
 *   নিজস্ব যে এআই আছে বা কোপাইলট আছে এটার রূপ থাকবে")।
 *
 * Before: the living "Ai" mark (21 Nov 2026) in rose/navy/blue; the two stars (still) only on the ABOS bar, Glass and Material.
 * Now: the two stars, living, everywhere — rose/navy/blue draw them through [[x-ui.ai-mark]] (this class says where);
 * Glass and Material already drew the same stars through [[x-shell.copilot-mark]] (their look CSS) and now they move the
 * same way (copilot-quick.css), their pages unchanged. Every copied look (SAP, Dynamics, Oracle, Odoo …) keeps its own
 * vendor's AI mark, pixel for pixel.
 *
 * ⓘ The look names live here, in PHP, not in a screen's Blade (EveryScreenObeysTheThemeTest): a screen asks
 * `AiMark::shows()` and never learns which look it is in.
 */
final class AiMark
{
    /** @var list<string> ABOS's own three looks — they draw [[x-ui.ai-mark]] (the two living stars) wherever Copilot shows */
    public const LOOKS = ['rose', 'navy', 'blue'];

    /** Does the signed-in person's current look (preview included) draw the two stars for Copilot? */
    public static function shows(): bool
    {
        // ⓘ no once(): a test signs in as several people in one run, and each must get their own look
        return self::isFor(self::current());
    }

    public static function isFor(string $look): bool
    {
        return in_array($look, self::LOOKS, true);
    }

    private static function current(): string
    {
        return LookRegistry::lookFor(LookPreview::orChosen(auth()->user()?->ui));
    }
}
