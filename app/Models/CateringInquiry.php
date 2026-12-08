<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Catering request submitted from the website's catering form.
 */
class CateringInquiry extends Model
{
    public const STATUSES = ['new', 'reviewing', 'quoted', 'booked', 'cancelled'];

    protected $fillable = [
        'reference_code', 'catering_package_id', 'client_name', 'email', 'phone', 'event_type',
        'event_date', 'estimated_guests', 'venue_location', 'preferred_package', 'notes',
        'status', 'admin_notes',
    ];

    protected $casts = [
        'event_date' => 'date',
        'estimated_guests' => 'integer',
    ];

    public function package(): BelongsTo
    {
        return $this->belongsTo(CateringPackage::class, 'catering_package_id');
    }
}
