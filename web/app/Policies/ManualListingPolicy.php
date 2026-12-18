<?php

namespace App\Policies;

use App\Models\ManualListing;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ManualListingPolicy
{
    public function viewAny(User $user): Response
    {
        return $this->adminOnly($user);
    }

    public function create(User $user): Response
    {
        return $this->adminOnly($user);
    }

    public function update(User $user, ManualListing $listing): Response
    {
        return $this->adminOnly($user);
    }

    public function delete(User $user, ManualListing $listing): Response
    {
        return $this->adminOnly($user);
    }

    /**
     * 404 rather than 403, so the admin pages do not give themselves away.
     */
    private function adminOnly(User $user): Response
    {
        return $user->is_admin ? Response::allow() : Response::denyAsNotFound();
    }
}
