<?php

namespace App\Policies;

use App\Models\Site;
use App\Models\User;

/**
 * Staff: view sites, edit SEO / contacts / notes, run checks.
 * Admin: everything, including adding and deleting sites.
 */
class SitePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Site $site): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    /** Staff may open the edit form; name, URL and monitoring are locked for them there. */
    public function update(User $user, Site $site): bool
    {
        return true;
    }

    public function delete(User $user, Site $site): bool
    {
        return $user->isAdmin();
    }

    public function deleteAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function check(User $user, Site $site): bool
    {
        return true;
    }
}
