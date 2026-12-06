<?php

namespace App\Policies;

use App\Models\JobAlert;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class JobAlertPolicy
{
    public function create(User $user): Response
    {
        if ($user->jobAlerts()->count() >= JobAlert::MAX_PER_USER) {
            return Response::deny('Anda sudah punya '.JobAlert::MAX_PER_USER.' alert. Hapus atau ubah salah satu dulu.');
        }

        return Response::allow();
    }

    /**
     * Someone else's alert answers 404 rather than 403, so trying ids does
     * not even reveal which alerts exist.
     */
    public function update(User $user, JobAlert $alert): Response
    {
        return $alert->user()->is($user)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function delete(User $user, JobAlert $alert): Response
    {
        return $this->update($user, $alert);
    }
}
