<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Link extends Model
{
    protected $fillable = ['label', 'url', 'show'];

    protected function casts(): array
    {
        return ['show' => 'boolean'];
    }
}
