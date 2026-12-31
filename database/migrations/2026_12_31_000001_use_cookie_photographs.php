<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Points the starter pictures at the photographs. Pictures uploaded in the admin panel are left alone. */
return new class extends Migration {
    private function move(string $from, string $to): void
    {
        foreach (['product_images' => 'path', 'order_items' => 'image'] as $table => $col) DB::table($table)->where($col, 'like', "$from%")->update([$col => DB::raw("replace($col, '$from', '$to')")]);
    }
    public function up(): void { $this->move('/img/cookies/', '/img/photos/'); }
    public function down(): void { $this->move('/img/photos/', '/img/cookies/'); }
};
