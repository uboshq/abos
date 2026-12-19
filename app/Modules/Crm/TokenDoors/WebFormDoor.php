<?php

declare(strict_types=1);

namespace App\Modules\Crm\TokenDoors;

use App\Core\Contracts\OpensByToken;
use App\Core\Support\TokenDoorKey;
use App\Modules\Crm\Models\WebForm;

/**
 * A website's lead form (POST /api/v1/crm/forms/{token}; 20 Dec 2026, excuses): the key is the form's 40-character token, only
 * while the form takes answers. [[TokenDoor]] then asks the company open, the form's branch active and CRM on and licensed -
 * 404 for all alike; [[WebForms::submit()]] keeps its own checks.
 */
final class WebFormDoor implements OpensByToken
{
    public function module(): string
    {
        return 'crm';
    }

    public function tokenParameter(): string
    {
        return 'token';
    }

    public function shape(): string
    {
        return '/^[A-Za-z0-9]{40}$/';
    }

    public function reason(): string
    {
        return 'A website\'s lead form - only places a lead or a complaint from what the visitor typed; nothing can be read back, '
            .'everyone gets the same thanks';
    }

    public function open(string $token): ?TokenDoorKey
    {
        $form = WebForm::query()->withoutGlobalScopes()->where('token', $token)->first();

        return $form === null || ! $form->is_active ? null
            : new TokenDoorKey((int) $form->company_id, $form->branch_id === null ? null : (int) $form->branch_id, $form);
    }
}
