<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TestMillingReportTrial extends Model
{
    protected $fillable = [
        'test_milling_report_id',
        'record_id',
        'variety',
        'palay_input_kg',
        'rice_kg',
        'time_started',
        'time_finished',
        'by_products_kg',
        'hull_kg',
    ];

    protected function casts(): array
    {
        return [
            'palay_input_kg' => 'decimal:3',
            'rice_kg' => 'decimal:3',
            'by_products_kg' => 'decimal:3',
            'hull_kg' => 'decimal:3',
        ];
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(TestMillingReport::class, 'test_milling_report_id');
    }
}
