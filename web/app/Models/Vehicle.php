<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Vehicle extends Model
{
    use SoftDeletes;

    /** user_id ve plate bilerek mass-assignment disinda: plaka yalnizca normalize edilmis haliyle atanir. */
    protected $fillable = ['brand', 'model', 'color'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
