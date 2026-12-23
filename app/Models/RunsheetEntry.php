<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RunsheetEntry extends Model
{
    protected $fillable = ['runsheet_id', 'site_id', 'day_of_week', 'tour_name', 'start_time', 'end_time', 'sequence'];

    public function runsheet(): BelongsTo
    {
        return $this->belongsTo(Runsheet::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }
}
