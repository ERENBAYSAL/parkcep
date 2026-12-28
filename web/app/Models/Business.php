<?php

namespace App\Models;

use App\Enums\BusinessStatus;
use App\Enums\CompanyType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Business extends Model
{
    protected $fillable = ['name', 'slug', 'status'];

    protected function casts(): array
    {
        return [
            'status' => BusinessStatus::class,
            'company_type' => CompanyType::class,
            'reviewed_at' => 'datetime',
            'phone_verified_at' => 'datetime',
        ];
    }

    /** Adres satırında kullanılan benzersiz kısa ad. */
    public static function uniqueSlug(string $name): string
    {
        $slug = Str::slug($name) ?: 'isletme';

        return self::where('slug', $slug)->exists() ? $slug.'-'.Str::lower(Str::random(4)) : $slug;
    }

    public function isActive(): bool
    {
        return $this->status === BusinessStatus::Active;
    }

    public function parkingLots(): HasMany
    {
        return $this->hasMany(ParkingLot::class);
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_id');
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
