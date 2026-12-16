<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\AssessmentDraft;
use App\Models\User;

/**
 * Any Compliance Officer can continue any draft, as with deadlines (DECISIONS D-47, D-72).
 */
class AssessmentDraftPolicy
{
    public function create(User $user): bool
    {
        return $user->hasRole(Role::ComplianceOfficer);
    }

    public function update(User $user, AssessmentDraft $draft): bool
    {
        return $user->hasRole(Role::ComplianceOfficer);
    }
}
