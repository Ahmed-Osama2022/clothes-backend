<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
  /**
   * Laravel's notifications table (same schema as `php artisan
   * make:notifications-table`), which is what Filament's bell reads.
   *
   * `notifiable` is a morph pair because notifications can target any model;
   * in this shop it is always a User. The payload is stored as JSON in `data`
   * and the id is a UUID so one admin's rows never collide with another's.
   */
  public function up(): void
  {
    Schema::create('notifications', function (Blueprint $table) {
      $table->uuid('id')->primary();
      $table->string('type');
      $table->morphs('notifiable');
      $table->text('data');
      $table->timestamp('read_at')->nullable();
      $table->timestamps();
    });
  }

  /**
   * Reverse the migrations.
   */
  public function down(): void
  {
    Schema::dropIfExists('notifications');
  }
};
