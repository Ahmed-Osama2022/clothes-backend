<?php

namespace App\Policies;

use App\Models\PageSection;
use App\Models\User;

/**
 * Back-office policy for the admin panel.
 *
 * Only shop admins (role `admin`) manage this resource; customers use the API
 * and never need these abilities. `deleteAny` and `reorder` are the abilities
 * Filament checks for bulk delete and drag-and-drop ordering in the tables.
 */
class PageSectionPolicy
{
  public function viewAny(User $user): bool
  {
    return $user->isAdmin();
  }

  public function view(User $user, PageSection $pageSection): bool
  {
    return $user->isAdmin();
  }

  public function create(User $user): bool
  {
    return $user->isAdmin();
  }

  public function update(User $user, PageSection $pageSection): bool
  {
    return $user->isAdmin();
  }

  public function delete(User $user, PageSection $pageSection): bool
  {
    return $user->isAdmin();
  }

  public function deleteAny(User $user): bool
  {
    return $user->isAdmin();
  }

  public function restore(User $user, PageSection $pageSection): bool
  {
    return $user->isAdmin();
  }

  public function forceDelete(User $user, PageSection $pageSection): bool
  {
    return $user->isAdmin();
  }

  public function reorder(User $user): bool
  {
    return $user->isAdmin();
  }
}
