<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Course extends Model
{
    protected $fillable = ['code', 'name', 'description', 'category', 'coefficient', 'is_active'];

    protected function casts(): array { return ['coefficient' => 'decimal:2', 'is_active' => 'boolean']; }
    public function schedules(): HasMany { return $this->hasMany(Schedule::class); }
}
