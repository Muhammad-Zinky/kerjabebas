<?php

namespace App\Policies;

use App\Models\Contract;
use App\Models\User;

class ContractPolicy
{
    public function view(User $user, Contract $contract): bool
    {
        return $user->id === $contract->client_id
            || $user->id === $contract->freelancer_id
            || $user->role === 'admin';
    }

    public function manageMilestones(User $user, Contract $contract): bool
    {
        return $user->id === $contract->client_id || $user->role === 'admin';
    }

    public function submitDeliverable(User $user, Contract $contract): bool
    {
        return $user->id === $contract->freelancer_id;
    }
}
