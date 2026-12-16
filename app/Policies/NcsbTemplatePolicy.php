<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\NcsbTemplate;
use App\Models\User;

/**
 * Compliance Officers and Admins manage the NCSB template versions (DECISIONS D-71).
 */
class NcsbTemplatePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Role::ComplianceOfficer, Role::Admin);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, NcsbTemplate $template): bool
    {
        return $this->viewAny($user);
    }
}
