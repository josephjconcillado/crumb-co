<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GiftMessage extends Model
{
    protected $guarded = [];
    protected $casts = ['is_anonymous' => 'boolean'];
}
