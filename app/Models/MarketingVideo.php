<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class MarketingVideo extends Model
{
    use HasFactory;

    protected $fillable = [
        'video_name',
        'editor_name',
        'upload_date',
        'working_start_date',
        'working_end_date',
        'status',
    ];

    protected $casts = [
        'upload_date' => 'date',
        'working_start_date' => 'date',
        'working_end_date' => 'date',
    ];
}
