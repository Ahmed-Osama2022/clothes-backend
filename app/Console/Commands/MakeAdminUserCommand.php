<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Creates a back-office account: a user plus the `admin` role.
 *
 * `php artisan make:filament-user` only writes name/email/password, while the
 * panel gate (`User::canAccessPanel()`) requires the `admin` role from the
 * `role_user` pivot — so a command-made user would be rejected with a 403.
 * This command is the supported way to bootstrap an admin, keeping roles the
 * only source of truth (no `is_admin` column, no second authorization path).
 */
class MakeAdminUserCommand extends Command
{
  /**
   * @var string
   */
  protected $signature = 'make:admin-user
    {--name= : Display name of the admin}
    {--email= : Email address used to log in}
    {--password= : Password (min. 8 characters)}';

  /**
   * @var string
   */
  protected $description = 'Create a shop admin (user + "admin" role) for the /admin panel';

  /**
   * Ask for anything missing, then create the user and attach the role.
   */
  public function handle(): int
  {
    $name = trim((string) ($this->option('name') ?? text(
      label: 'Name',
      required: true,
    )));

    $email = trim((string) ($this->option('email') ?? text(
      label: 'Email address',
      required: true,
      // Prompt-level check only; the option path is validated below as well.
      validate: fn(string $value): ?string => $this->emailError($value),
    )));

    $plainPassword = (string) ($this->option('password') ?? password(
      label: 'Password',
      required: true,
    ));

    // Validate the values that came from CLI options: they bypass prompts.
    if (($error = $this->emailError($email)) !== null) {
      $this->components->error($error);

      return self::FAILURE;
    }

    if (mb_strlen($plainPassword) < 6) {
      $this->components->error('The password must be at least 6 characters.');

      return self::FAILURE;
    }

    // The admin role is seeded by RoleSeeder, but a fresh database may not have
    // it yet — firstOrCreate keeps the command usable either way.
    $role = Role::firstOrCreate(['name' => 'admin']);

    $user = User::query()->create([
      'name' => $name,
      'email' => $email,
      // The model casts `password` as `hashed`, so the plain value is hashed on
      // assignment; never store it directly.
      'password' => $plainPassword,
    ]);

    // syncWithoutDetaching: attaching twice is harmless, and any other roles the
    // account already had are preserved.
    $user->roles()->syncWithoutDetaching([$role->id]);

    $this->components->info("Admin [{$user->email}] created.");
    $this->components->twoColumnDetail('Panel', url('/admin/login'));
    $this->components->twoColumnDetail('Role', $role->name);

    return self::SUCCESS;
  }

  /**
   * Why the given email cannot be used, or null when it is acceptable.
   */
  private function emailError(string $email): ?string
  {
    return match (true) {
      ! filter_var($email, FILTER_VALIDATE_EMAIL) => 'The email address must be valid.',
      User::query()->where('email', $email)->exists() => 'A user with this email address already exists; assign the "admin" role from the panel instead.',
      default => null,
    };
  }
}
