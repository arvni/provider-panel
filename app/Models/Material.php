<?php

namespace App\Models;

use App\Models\Concerns\BelongsToReferrer;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int|null $referrer_id
 */
class Material extends Model
{
    use BelongsToReferrer, HasFactory;

    protected $fillable = [
        'referrer_id',
        'order_material_id',
        'sample_type_id',
        'barcode',
        'expire_date',
    ];

    protected $casts = [
        'expire_date' => 'datetime:Y-m-d',
    ];

    public function Sample()
    {
        return $this->hasOne(Sample::class);
    }

    public function SampleType()
    {
        return $this->belongsTo(SampleType::class);
    }

    public function OrderMaterial()
    {
        return $this->belongsTo(OrderMaterial::class);
    }

    public function User()
    {
        return $this->belongsTo(User::class);
    }

    public function scopeUsed($query)
    {
        return $query->whereHas('Sample', function ($q) {
            $q->whereNotNull('samples.id');
        });
    }
}
