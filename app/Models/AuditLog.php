<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    protected $guarded = [];
    protected $casts = ['changes' => 'array', 'created_at' => 'datetime'];

    public $timestamps = false;
    public function user() { return $this->belongsTo(User::class); }
    public static function record(string $action, ?string $subject = null, array $changes = []): void
    {
        static::create(['user_id' => auth()->id(), 'action' => $action, 'subject' => $subject, 'changes' => $changes ?: null, 'ip' => request()->ip()]);
    }
}
