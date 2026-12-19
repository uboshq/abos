<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\AnswersAnInboundReply;
use App\Core\Licence\LicensedModules;
use App\Core\Module\ModuleRegistry;

/**
 * Every module's [[AnswersAnInboundReply]] (`inbound_replies` in module.php), asked in module order; the first that takes the
 * reply ends it. Only modules switched on for this company and licensed are asked. Core never names a module.
 */
final class InboundReplyBook
{
    public function __construct(
        private readonly ModuleRegistry $modules,
        private readonly MenuSwitches $switches,
        private readonly SettingsService $settings,
    ) {}

    public function answer(string $phone, string $text): bool
    {
        $phone = DuplicateGuard::normalisePhone($phone);
        $text = mb_substr(trim($text), 0, 500);

        if ($phone === '' || $text === '') {
            return false;
        }

        foreach ($this->modules->all() as $module) {
            if ($module->inboundReplies === [] || ! $this->switches->moduleIsOn($this->settings, $module) || ! app(LicensedModules::class)->covers($module->code)) {
                continue;
            }
            foreach ($module->inboundReplies as $class) {
                $responder = app($class);
                if ($responder instanceof AnswersAnInboundReply && $responder->handles($phone, $text)) {
                    return true;
                }
            }
        }

        return false;
    }
}
