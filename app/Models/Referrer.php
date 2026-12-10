<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A center (the LIS's referrer). It owns the center's orders, patients and
 * pre-orders; its users share them. The id is the LIS referrer id.
 *
 * @property int $id
 * @property string $name
 * @property string|null $email
 * @property string|null $phone
 * @property array|null $meta
 * @property bool $active
 * @property int|null $owner_user_id
 */
class Referrer extends Model
{
    public $incrementing = false;

    protected $fillable = ['id', 'name', 'email', 'phone', 'meta', 'active', 'owner_user_id'];

    protected $casts = [
        'meta' => 'json',
        'active' => 'boolean',
    ];

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    /**
     * @return BelongsToMany<Test, $this>
     */
    public function tests(): BelongsToMany
    {
        return $this->belongsToMany(Test::class, 'referrer_test')->withTimestamps();
    }

    /**
     * The user records arriving from the LIS are filed under: the owner, or
     * the center's first user when no owner is set.
     */
    public function primaryUser(): ?User
    {
        return $this->owner ?? $this->users()->orderBy('id')->first();
    }

    /**
     * The user a LIS referrer id files records under, or null when the panel
     * does not know that center.
     */
    public static function primaryUserFor(int|string|null $referrerId): ?User
    {
        if (! $referrerId) {
            return null;
        }

        return static::find($referrerId)?->primaryUser()
            ?? User::where('referrer_id', $referrerId)->orderBy('id')->first();
    }
}
