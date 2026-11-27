<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable([
    'name',
    'slug',
])]
class Tag extends Model
{
    public function jobs(): BelongsToMany
    {
        return $this->belongsToMany(Job::class, 'job_tag', 'tag_id', 'job_id');
    }
}
