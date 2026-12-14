<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Http\Middleware\SetLocale;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements FilamentUser
{
  use HasFactory, Notifiable, HasApiTokens;

  /**
   * The attributes that are mass assignable.
   *
   * @var array<int, string>
   */
  protected $fillable = [
    'name',
    'email',
    'locale',
    'password',
  ];

  /**
   * The attributes that should be hidden for serialization.
   *
   * @var array<int, string>
   */
  protected $hidden = [
    'password',
    'remember_token',
  ];

  /**
   * Get the attributes that should be cast.
   *
   * @return array<string, string>
   */
  protected function casts(): array
  {
    return [
      'email_verified_at' => 'datetime',
      'password' => 'hashed',
    ];
  }

  /**
   * The roles assigned to this user (many-to-many via the role_user pivot).
   */
  public function roles(): BelongsToMany
  {
    return $this->belongsToMany(Role::class);
  }

  /**
   * The orders this customer has placed.
   */
  public function orders(): HasMany
  {
    return $this->hasMany(Order::class);
  }

  /**
   * Whether the user holds the given role (by machine name).
   */
  public function hasRole(string $name): bool
  {
    return $this->roles()->where('name', $name)->exists();
  }

  /**
   * Scope every shop admin (the recipients of panel notifications).
   *
   * @param  \Illuminate\Database\Eloquent\Builder<User>  $query
   * @return \Illuminate\Database\Eloquent\Builder<User>
   */
  public function scopeAdmins(Builder $query): Builder
  {
    return $query->whereHas('roles', fn (Builder $roles): Builder => $roles->where('name', 'admin'));
  }

  /**
   * The language this user reads in the panel.
   *
   * Stored in `users.locale` (written when the topbar language circle is used)
   * so queued admin notifications can be rendered in the recipient's language,
   * where no session is available. Unknown/stale values fall back to APP_LOCALE.
   */
  public function panelLocale(): string
  {
    return is_string($this->locale) && in_array($this->locale, SetLocale::SUPPORTED, true)
      ? $this->locale
      : (string) config('app.locale');
  }

  /**
   * The private websocket channel this user subscribes to.
   *
   * One channel per user, shared by everything that pushes to them: Filament's
   * bell (`database-notifications.sent`), the admin toast (`admin-alert`) and
   * the storefront's order-status updates (`order-status-changed`). Mirrors
   * Filament's own naming so `routes/channels.php` and both clients agree.
   */
  public function notificationChannelName(): string
  {
    if (method_exists($this, 'receivesBroadcastNotificationsOn')) {
      return $this->receivesBroadcastNotificationsOn();
    }

    return str_replace('\\', '.', static::class) . '.' . $this->getKey();
  }

  /**
   * Only shop admins may open the back office; customers authenticate against
   * the API with Sanctum and never see the panel.
   */
  public function canAccessPanel(Panel $panel): bool
  {
    return $this->isAdmin();
  }

  /**
   * Convenience check used to gate "admin-only" routes.
   */
  public function isAdmin(): bool
  {
    return $this->hasRole('admin');
  }
}
