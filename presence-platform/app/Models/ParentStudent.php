<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ParentStudent extends Model
{
    protected $table = 'parent_students';
    protected $fillable = ['parent_id', 'student_id', 'relationship', 'is_primary_contact'];
    protected function casts(): array { return ['is_primary_contact' => 'boolean']; }
    public function parent(): BelongsTo { return $this->belongsTo(User::class, 'parent_id'); }
    public function student(): BelongsTo { return $this->belongsTo(Student::class); }
}
