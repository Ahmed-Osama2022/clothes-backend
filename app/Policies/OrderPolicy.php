<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;

class OrderPolicy
{
  /**
   * Any authenticated user may ask for the list; the controller scopes what
   * they actually receive (admins: the whole shop, customers: their own
   * orders), so this gate only rejects guests.
   */
  public function viewAny(User $user): bool
  {
    return true;
  }

  /**
   * A customer sees only their own orders; admins see every order.
   */
  public function view(User $user, Order $order): bool
  {
    return $user->isAdmin() || $order->user_id === $user->id;
  }

  /**
   * Checkout is authenticated: the route middleware guarantees a customer.
   */
  public function create(User $user): bool
  {
    return true;
  }

  /**
   * Status changes are the fulfilment team's job.
   */
  public function update(User $user, Order $order): bool
  {
    return $user->isAdmin();
  }

  /**
   * Deleting an order erases its history, so admins only.
   */
  public function delete(User $user, Order $order): bool
  {
    return $user->isAdmin();
  }
}
