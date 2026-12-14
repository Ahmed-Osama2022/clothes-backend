<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
  /**
   * The admin's own panel language.
   *
   * The panel used to keep the choice only in the session, which meant a queue
   * worker (writing admin notifications) had no way to know which language an
   * admin reads. Persisting it per user lets notifications be rendered in the
   * recipient's language and keeps the choice across devices.
   */
  public function up(): void
  {
    Schema::table('users', function (Blueprint $table) {
      $table->string('locale', 5)->nullable()->after('email');
    });
  }

  /**
   * Reverse the migrations.
   */
  public function down(): void
  {
    Schema::table('users', function (Blueprint $table) {
      $table->dropColumn('locale');
    });
  }
};
