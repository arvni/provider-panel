<?php

namespace App\Models\Concerns;

use App\Models\Referrer;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * For center-owned records: the referrer owns the record, user_id is who
 * created it.
 *
 * A center user sees everything of their center; a user with no referrer
 * (BION staff) keeps seeing only what they created themselves.
 *
 * @mixin Model
 */
trait BelongsToReferrer
{
    public static function bootBelongsToReferrer(): void
    {
        static::creating(function (Model $model) {
            if (empty($model->getAttribute('referrer_id')) && ! empty($model->getAttribute('user_id'))) {
                $model->setAttribute('referrer_id', User::query()->whereKey($model->getAttribute('user_id'))->value('referrer_id'));
            }
        });
    }

    /**
     * @return BelongsTo<Referrer, $this>
     */
    public function referrer(): BelongsTo
    {
        return $this->belongsTo(Referrer::class);
    }

    /**
     * Records the given user may see as their own: their center's, or for a
     * user with no center, the ones they created.
     */
    public function scopeOwnedBy(Builder $query, User $user): Builder
    {
        $table = $this->getTable();

        return $user->referrer_id
            ? $query->where("$table.referrer_id", $user->referrer_id)
            : $query->where("$table.user_id", $user->id);
    }

    /**
     * Same as ownedBy(), from a user id (as the webhooks carry it).
     */
    public function scopeOwnedByUserId(Builder $query, int $userId): Builder
    {
        $user = User::query()->find($userId, ['id', 'referrer_id']);

        return $user
            ? $this->scopeOwnedBy($query, $user)
            : $query->whereRaw('1 = 0');
    }

    /**
     * Who hears about this record: every active user of its center, or its
     * creator when it has no center (or the center has no active user).
     *
     * @return Collection<int, User>
     */
    public function centerRecipients(): Collection
    {
        $referrerId = $this->getAttribute('referrer_id');
        $users = $referrerId
            ? User::query()->where('referrer_id', $referrerId)->where('active', true)->orderBy('id')->get()
            : new Collection;

        if ($users->isEmpty() && $this->getAttribute('user_id')) {
            $creator = User::query()->find($this->getAttribute('user_id'));
            if ($creator) {
                $users->push($creator);
            }
        }

        return $users;
    }

    /**
     * Whether the user may treat this record as their own.
     */
    public function isOwnedBy(User $user): bool
    {
        return $user->referrer_id
            ? (int) $this->getAttribute('referrer_id') === (int) $user->referrer_id
            : (int) $this->getAttribute('user_id') === (int) $user->id;
    }
}
