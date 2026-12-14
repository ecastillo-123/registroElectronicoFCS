<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Membership extends Model
{
    use HasFactory;

    protected $connection = 'central';

    protected $table = 'user_company';

    protected $fillable = [
        'user_id',
        'company_id',
        'role',
        'active',
        'bootstrap_exception',
    ];

    protected $casts = [
        'active' => 'boolean',
        'bootstrap_exception' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
