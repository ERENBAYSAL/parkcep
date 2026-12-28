<?php

namespace App\Models;

use App\Enums\StaffPermission;
use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * Veritabani varsayilanlariyla ayni olmali: yeni olusturulan nesne
     * veritabanindan geri okunmadan da dogru davransin.
     */
    protected $attributes = [
        'role' => 'customer',
        'is_active' => true,
    ];

    /**
     * role, business_id, is_active ve iki asamali dogrulama alanlari bilerek
     * mass-assignment disinda: yalnizca servis katmaninda acikca atanir.
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'two_factor_last_counter',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
            'activated_at' => 'datetime',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'array',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_last_counter' => 'integer',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function assignedParkingLots(): BelongsToMany
    {
        return $this->belongsToMany(ParkingLot::class)->withTimestamps();
    }

    public function permissions(): HasMany
    {
        return $this->hasMany(UserPermission::class);
    }

    public function isPlatformAdmin(): bool
    {
        return $this->role === UserRole::PlatformAdmin;
    }

    public function isBusinessAdmin(): bool
    {
        return $this->role === UserRole::BusinessAdmin;
    }

    public function isStaff(): bool
    {
        return $this->role === UserRole::Staff;
    }

    public function isCustomer(): bool
    {
        return $this->role === UserRole::Customer;
    }

    /** Platform ve isletme yoneticileri icin iki asamali dogrulama zorunludur. */
    public function requiresTwoFactor(): bool
    {
        return in_array($this->role, [UserRole::PlatformAdmin, UserRole::BusinessAdmin], true);
    }

    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_confirmed_at !== null && $this->two_factor_secret !== null;
    }

    /**
     * Isletme yoneticisi isletme icindeki tum izinlere sahiptir,
     * personel yalnizca kendisine verilen izinlere. Pasif hesap hicbir izne sahip degildir.
     */
    public function hasStaffPermission(StaffPermission $permission): bool
    {
        if (! $this->is_active) {
            return false;
        }

        if ($this->isBusinessAdmin()) {
            return true;
        }

        if (! $this->isStaff()) {
            return false;
        }

        return $this->permissions()->where('permission', $permission->value)->exists();
    }

    /**
     * Isletme yoneticisi kendi isletmesinin her otoparkina, personel yalnizca atandigi otoparka erisir.
     */
    public function canAccessParkingLot(ParkingLot $lot): bool
    {
        if (! $this->is_active || $this->business_id === null) {
            return false;
        }

        if ((int) $lot->business_id !== (int) $this->business_id) {
            return false;
        }

        if ($this->isBusinessAdmin()) {
            return true;
        }

        if ($this->isStaff()) {
            return $this->assignedParkingLots()->whereKey($lot->getKey())->exists();
        }

        return false;
    }
}
