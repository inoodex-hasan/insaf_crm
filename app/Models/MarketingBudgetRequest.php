<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MarketingBudgetRequest extends Model
{
    use HasFactory;

    public const PLATFORMS = [
        'Facebook',
        'Instagram',
        'Google Ad',
        'Website',
        'YouTube',
        'Others',
    ];

    protected $fillable = [
        'platform',
        'month',
        'total_cost',
        'received_amount',
        'status',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'total_cost' => 'decimal:2',
        'received_amount' => 'decimal:2',
    ];

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
