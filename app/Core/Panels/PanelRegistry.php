<?php

declare(strict_types=1);

namespace App\Core\Panels;

use App\Core\Module\ModuleRegistry;
use App\Core\Services\MenuSwitches;
use App\Core\Services\SettingsService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;

/**
 * রেকর্ডের পাতায় মডিউলদের প্যানেল ([[ContributesPanels]]) — যে মডিউল বন্ধ, তার প্যানেল আসে না।
 */
final class PanelRegistry
{
    public function __construct(
        private readonly ModuleRegistry $modules,
        private readonly MenuSwitches $switches,
        private readonly SettingsService $settings,
    ) {}

    /** @return list<View> */
    public function forRecord(string $entity, Model $record): array
    {
        $panels = [];
        foreach ($this->modules->all() as $module) {
            if ($module->panels === [] || ! $this->switches->moduleIsOn($this->settings, $module)) {
                continue;
            }
            foreach ($module->panels as $provider) {
                foreach ($provider::panelsFor($entity, $record) as $panel) {
                    $panels[] = $panel;
                }
            }
        }

        return $panels;
    }
}
