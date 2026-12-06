<?php

namespace App\Policies;

use App\Models\JobApplication;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class JobApplicationPolicy
{
    /**
     * Someone else's tracker row answers 404, like alerts: trying ids does
     * not reveal which rows exist.
     */
    public function update(User $user, JobApplication $application): Response
    {
        return $application->user()->is($user)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function delete(User $user, JobApplication $application): Response
    {
        return $this->update($user, $application);
    }
}
