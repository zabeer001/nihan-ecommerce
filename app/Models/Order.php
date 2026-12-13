<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Order extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    protected $hidden = ['tracking_hash'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
