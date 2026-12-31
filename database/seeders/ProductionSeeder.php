<?php

namespace Database\Seeders;

use App\Models\{Role, User};
use Illuminate\Database\Seeder;

/** Roles, zones, slots, box sizes and the first administrator. Safe to run again. */
class ProductionSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(BaseSeeder::class);
        $email = strtolower((string) env('ADMIN_EMAIL')); $pass = (string) env('ADMIN_PASSWORD');
        if (! $email || strlen($pass) < 10) { $this->command->error('Set ADMIN_EMAIL and ADMIN_PASSWORD (10 characters or more) in .env, run "php artisan config:clear", then run this again.'); return; }
        User::firstOrCreate(['email' => $email], ['role_id' => Role::where('name', 'admin')->value('id'), 'name' => env('ADMIN_NAME', 'Shop Owner'), 'password' => $pass, 'email_verified_at' => now()]);
        $this->command->info("Administrator ready: $email. Remove ADMIN_PASSWORD from .env now.");
    }
}
