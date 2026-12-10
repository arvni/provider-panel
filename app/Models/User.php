<?php

namespace App\Models;

use App\Traits\Searchable;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasApiTokens, HasFactory, HasRoles, Notifiable, Searchable;

    /**
     * The default role granted to providers synced from the LIS server. It
     * bundles the provider-facing permissions (see PROVIDER_PERMISSIONS) and is
     * seeded by RoleAndPermissionSeeder.
     */
    public const PROVIDER_ROLE = 'provider';

    /**
     * The canonical set of provider-facing permissions that gate the (non-admin)
     * left-menu pages and their actions. Kept as the reference list used to seed
     * the provider role; access is now granted purely by the permissions a user
     * holds (via a role) — a user with no role has no access.
     *
     * @var array<int, string>
     */
    public const PROVIDER_PERMISSIONS = [
        'Order.Index',
        'Order.Create',
        'Patient.Index',
        'Sample.Index',
        'CollectRequest.Index',
        'OrderMaterial.Index',
        'OrderMaterial.Create',
        'Test.Index',
        'PreOrder.Index',
        'PreOrder.Create',
    ];

    /**
     * @var array|string[]
     */
    public array $searchable = ['name', 'userName', 'email', 'mobile'];

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'userName',
        'email',
        'password',
        'meta',
        'mobile',
        'active',
        'referrer_id',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'active' => 'boolean',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'mobile_verified_at' => 'datetime',
        'meta' => 'json',
        'invited_at' => 'datetime',
        'invite_accepted_at' => 'datetime',
    ];

    public function RegisteredPatients()
    {
        return $this->hasMany(Patient::class);
    }

    public function isActive($query)
    {
        return $query->where('active', true);
    }

    public function Patients()
    {
        return $this->hasMany(Patient::class);
    }

    public function Orders()
    {
        return $this->hasMany(Order::class);
    }

    public function OrderMaterials()
    {
        return $this->hasMany(OrderMaterial::class);
    }

    /**
     * The tests this user may order. For a center user that is the center's
     * list (referrer_test), shared by the whole team; a user with no center
     * keeps a personal list (test_user).
     *
     * @return BelongsToMany<Test, $this>
     */
    public function Tests()
    {
        if ($this->referrer_id) {
            return $this->belongsToMany(Test::class, 'referrer_test', 'referrer_id', 'test_id', 'referrer_id', 'id')
                ->withTimestamps();
        }

        return $this->belongsToMany(Test::class);
    }

    /**
     * @return BelongsTo<Referrer, $this>
     */
    public function referrer(): BelongsTo
    {
        return $this->belongsTo(Referrer::class);
    }

    /**
     * Whether this user is the owner of their center.
     */
    public function isReferrerOwner(): bool
    {
        return $this->referrer_id !== null
            && (int) $this->referrer?->owner_user_id === (int) $this->id;
    }

    /**
     * The notification switches this user has explicitly set. Absent rows mean
     * "not configured", which reads as enabled.
     */
    public function notificationPreferences(): HasMany
    {
        return $this->hasMany(NotificationPreference::class);
    }

    /**
     * Whether this user is on the receiving end of the lab-wide admin
     * notifications, and so should be offered switches for them.
     *
     * Mirrors the recipient query in AdminNotificationService::getAdminUsers():
     * the dedicated 'notify' account plus anyone holding the admin role.
     *
     * The name comparison is deliberately case-insensitive. That query asks for
     * 'admin' while the seeder creates the role as 'Admin', and it only ever
     * matches because MySQL compares strings case-insensitively by default.
     * hasRole() compares in PHP, where it would not -- so an actual admin would
     * be told they receive nothing.
     */
    public function receivesAdminNotifications(): bool
    {
        return $this->userName === 'notify'
            || $this->getRoleNames()->contains(
                fn (string $role) => strcasecmp($role, 'admin') === 0
            );
    }

    /**
     * Whether the user may access a provider-facing feature. Access is granted
     * solely by the permissions the user holds (through an assigned role); a user
     * without a role — and therefore without permissions — has no access.
     */
    public function hasAccess(string $permission): bool
    {
        return $this->can($permission);
    }

    /**
     * The effective permission names used to drive menu/UI visibility on the
     * front-end: the real permissions the user holds via their assigned roles.
     *
     * @return Collection<int, string>
     */
    public function effectivePermissions()
    {
        return $this->getAllPermissions()->pluck('name');
    }
}
