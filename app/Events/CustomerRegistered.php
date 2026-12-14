<?php

namespace App\Events;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Someone registered a storefront account.
 *
 * Only the public API registration dispatches this; users created inside the
 * panel (staff accounts) do not, which is why admins are not notified about
 * accounts they created themselves.
 */
class CustomerRegistered
{
  use Dispatchable;

  public function __construct(
    public readonly User $user,
  ) {}
}
