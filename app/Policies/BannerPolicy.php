<?php

namespace App\Policies;

use App\Models\Banner;
use App\Models\User;

/**
 * Banners are back-office marketing content: only shop admins see or change
 * them. Shoppers read the live list through GET /api/v1/banners.
 */
class BannerPolicy
{
  public function viewAny(User $user): bool
  {
    return $user->isAdmin();
  }

  public function view(User $user, Banner $banner): bool
  {
    return $user->isAdmin();
  }

  public function create(User $user): bool
  {
    return $user->isAdmin();
  }

  public function update(User $user, Banner $banner): bool
  {
    return $user->isAdmin();
  }

  public function delete(User $user, Banner $banner): bool
  {
    return $user->isAdmin();
  }

  public function deleteAny(User $user): bool
  {
    return $user->isAdmin();
  }

  public function reorder(User $user): bool
  {
    return $user->isAdmin();
  }
}
