<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MisCase extends Model
{
    use HasFactory;

    protected $fillable = [
        'site_id',
        'case_type',
        'noting_no',
        'concerned_wing',
        'source',
        'status',
        'remarks',
        'created_by',
    ];

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
