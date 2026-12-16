<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TestMillingReport extends Model
{
    protected $fillable = [
        'pile_id',
        'form_type',
        'conduct_number',
        'report_date',
        'region',
        'rice_mill',
        'location',
        'mill_type',
        'input_capacity_tons',
        'milling_degree',
        'remarks',
        'prepared_by',
        'noted_by',
    ];

    protected function casts(): array
    {
        return [
            'report_date' => 'date',
            'conduct_number' => 'integer',
            'input_capacity_tons' => 'decimal:3',
        ];
    }

    public function pile(): BelongsTo
    {
        return $this->belongsTo(Pile::class);
    }

    public function trials(): HasMany
    {
        return $this->hasMany(TestMillingReportTrial::class);
    }
}
