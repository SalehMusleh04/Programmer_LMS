<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AdminAiSetting extends Model
{
    protected $fillable = ['key', 'value'];

    protected $hidden = ['value'];

    protected function casts(): array
    {
        return ['value' => 'encrypted:array'];
    }
}
