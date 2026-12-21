<?php

declare(strict_types=1);

namespace Database\Seeders\DemoBusiness;

use App\Models\Company;
use App\Models\User;

/**
 * Opens (or finds) the demo company a data file describes, and lets its shop user in.
 *
 * The real one is abos-64's BusinessKindSetup (CO, 20 Dec 2026): pick a kind and the modules, menus, roles and settings set
 * themselves. Until it is bound in the container, [[ProvisionedDemoCompany]] stands in (the plain company provisioner, no
 * kind-specific switches). Bind the real one with
 *     $this->app->bind(OpensADemoCompany::class, YourSetup::class);
 * and demo:business uses it with no other change.
 *
 * Contract: idempotent - a company with the file's code already there is returned as it is (its branches added if missing);
 * the shop user is created when missing, with a random password nobody sees (the owner's password is set later by CO,
 * never in code or a log), joined to this company only, as its business admin - never the platform owner, never user 1.
 */
interface OpensADemoCompany
{
    /** @return array{company: Company, user: User, opened: bool} opened = false when it was already there */
    public function open(BusinessFile $file): array;
}
