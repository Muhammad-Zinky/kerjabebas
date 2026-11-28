<?php

namespace App\Policies;

use App\Models\Job;
use App\Models\Proposal;
use App\Models\User;

class ProposalPolicy
{
    public function create(User $user, Job $job): bool
    {
        return $user->role === 'freelancer'
            && $job->status === 'open'
            && $job->client_id !== $user->id;
    }

    public function shortlist(User $user, Proposal $proposal): bool
    {
        return $user->id === $proposal->job->client_id || $user->role === 'admin';
    }

    public function accept(User $user, Proposal $proposal): bool
    {
        return ($user->id === $proposal->job->client_id || $user->role === 'admin')
            && $proposal->job->status === 'open'
            && $proposal->status !== 'accepted';
    }
}
