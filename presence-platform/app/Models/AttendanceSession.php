<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AttendanceSession extends Model
{
    protected $fillable = ['schedule_id', 'opened_by', 'session_date', 'opened_at', 'closed_at', 'status', 'qr_token', 'notes'];
    protected function casts(): array { return ['session_date' => 'date', 'opened_at' => 'datetime', 'closed_at' => 'datetime']; }
    public function schedule(): BelongsTo { return $this->belongsTo(Schedule::class); }
    public function opener(): BelongsTo { return $this->belongsTo(User::class, 'opened_by'); }
    public function attendances(): HasMany { return $this->hasMany(Attendance::class); }
}
