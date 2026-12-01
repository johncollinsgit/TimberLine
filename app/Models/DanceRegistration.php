<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class DanceRegistration extends Model
{
    use HasUuids;

    protected $fillable = ['tenant_id', 'family_id', 'marketing_profile_id', 'program_id', 'session_id', 'camp_start_date', 'family_details', 'status', 'active_key'];

    protected function casts(): array
    {
        return ['family_details' => 'encrypted:array'];
    }

    public function forPortal(): array
    {
        $details = $this->family_details;

        return [
            'id' => $this->id, 'programId' => $this->program_id, 'sessionId' => $this->session_id ?: null,
            'campStartDate' => $this->camp_start_date, 'parentName' => $details['parentName'],
            'email' => $details['email'], 'phone' => $details['phone'], 'dancers' => $details['dancers'],
            'status' => $this->status, 'createdAt' => $this->created_at->toIso8601String(),
        ];
    }
}
