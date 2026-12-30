<?php

namespace App\Models;

use App\Models\Concerns\HasTenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FieldServiceJobNotification extends Model
{
    use HasTenantScope;

    protected $fillable = [
        'tenant_id', 'field_service_job_id', 'field_service_job_note_id', 'user_id',
        'channel', 'event_type', 'event_key', 'status', 'provider_message_id', 'failure_code', 'sent_at', 'read_at', 'metadata',
    ];

    protected $casts = [
        'tenant_id' => 'integer',
        'field_service_job_id' => 'integer',
        'field_service_job_note_id' => 'integer',
        'user_id' => 'integer',
        'sent_at' => 'datetime',
        'read_at' => 'datetime',
        'metadata' => 'array',
    ];

    /** Resolve previous material alerts from their existing event key, without modifying history. */
    public function mobileDestination(): array
    {
        $destination = ['kind' => 'field_service_job', 'id' => (int) $this->field_service_job_id]
            + (array) data_get($this->metadata, 'destination', []);
        if (in_array($this->event_type, ['material_requested', 'material_claimed', 'material_purchased', 'material_received'], true)) {
            $destination['tab'] = 'materials';
            $prefix = str_replace('_', '-', $this->event_type);
            if (preg_match('/^'.$prefix.':([1-9][0-9]*)(?::|$)/D', (string) $this->event_key, $match)) {
                $destination['material_id'] = (int) $match[1];
            }
        } elseif ($this->event_type === 'comment') {
            $destination['tab'] = 'updates';
        }

        return $destination;
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(FieldServiceJob::class, 'field_service_job_id');
    }

    public function note(): BelongsTo
    {
        return $this->belongsTo(FieldServiceJobNote::class, 'field_service_job_note_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
