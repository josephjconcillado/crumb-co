<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/** Development data: the menu plus test logins. Never run this one in production. */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) { $this->command->error('Use: php artisan db:seed --class=ProductionSeeder --force'); return; }
        $this->call([BaseSeeder::class, MenuSeeder::class, DevUsersSeeder::class]);
    }
}
