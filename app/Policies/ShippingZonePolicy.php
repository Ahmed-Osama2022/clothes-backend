<?php

namespace App\Policies;

use App\Models\ShippingZone;
use App\Models\User;

/**
 * Delivery rates are back-office data: only shop admins see or change them.
 * Customers read the active list through GET /api/v1/shipping-zones.
 */
class ShippingZonePolicy
{
  public function viewAny(User $user): bool
  {
    return $user->isAdmin();
  }

  public function view(User $user, ShippingZone $zone): bool
  {
    return $user->isAdmin();
  }

  public function create(User $user): bool
  {
    return $user->isAdmin();
  }

  public function update(User $user, ShippingZone $zone): bool
  {
    return $user->isAdmin();
  }

  public function delete(User $user, ShippingZone $zone): bool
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
