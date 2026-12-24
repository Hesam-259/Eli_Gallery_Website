<?php

namespace App\Livewire\Concerns;

/**
 * Server-side authorization helper for Livewire admin components.
 * Never rely on hidden buttons or navigation menus for access control.
 */
trait AuthorizesAdmin
{
    protected function authorizeAdmin(string $permission): void
    {
        $user = auth()->user();

        abort_unless(
            $user && $user->isAdmin() && $user->is_active && $user->hasPermission($permission),
            403,
            'شما مجوز انجام این عملیات را ندارید.'
        );
    }
}
