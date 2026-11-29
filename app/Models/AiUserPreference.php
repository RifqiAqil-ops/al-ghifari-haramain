<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiUserPreference extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'preferred_language',
        'conversation_tone',
        'response_length',
        'default_mode',
        'custom_instructions',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
