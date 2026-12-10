<?php

namespace App\Models;

use App\Models\Concerns\BelongsToReferrer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A center action sent to the LIS, kept until the LIS reports it applied or refused. *
 * @property int|null $referrer_id
 */
class PreOrderAction extends Model
{
    use BelongsToReferrer;

    public const PENDING = 'pending';

    public const DONE = 'done';

    public const FAILED = 'failed';

    protected $fillable = ['uuid', 'user_id', 'referrer_id', 'pre_order_id', 'type', 'payload', 'status', 'error'];

    protected $casts = [
        'payload' => 'array',
    ];

    /**
     * @return BelongsTo<PreOrder, $this>
     */
    public function PreOrder(): BelongsTo
    {
        return $this->belongsTo(PreOrder::class);
    }
}
