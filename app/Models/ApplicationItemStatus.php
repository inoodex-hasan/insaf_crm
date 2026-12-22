<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApplicationItemStatus extends Model
{
    protected $fillable = [
        'application_id',
        'application_setting_item_id',
        'is_checked',
        'item_date',
        'note',
        'updated_by',
    ];

    protected $casts = [
        'is_checked' => 'boolean',
        'item_date' => 'date',
    ];

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    public function settingItem(): BelongsTo
    {
        return $this->belongsTo(ApplicationSettingItem::class, 'application_setting_item_id');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
