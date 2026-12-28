<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Uygulama ici bildirim. Kayitlar yalnizca NotificationService uzerinden olusur;
 * kullanici yalnizca kendi bildirimlerini okundu isaretleyebilir.
 */
class UserNotification extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'user_notifications';

    /** Hicbir alan mass-assignment ile atanmaz. */
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'read_at' => 'datetime',
        ];
    }
}
