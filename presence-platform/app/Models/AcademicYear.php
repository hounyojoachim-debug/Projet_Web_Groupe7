<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AcademicYear extends Model
{
    protected $fillable = ['name', 'starts_on', 'ends_on', 'is_current'];
    protected function casts(): array { return ['starts_on' => 'date', 'ends_on' => 'date', 'is_current' => 'boolean']; }
    public function schoolClasses(): HasMany { return $this->hasMany(SchoolClass::class); }
    public function schedules(): HasMany { return $this->hasMany(Schedule::class); }
}
