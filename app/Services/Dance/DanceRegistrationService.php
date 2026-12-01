<?php

namespace App\Services\Dance;

use App\Models\DanceRegistration;
use App\Models\MarketingProfile;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Marketing\CanonicalMarketingProfileResolver;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DanceRegistrationService
{
    private const TIME_ZONE = 'America/New_York';

    private const TRANSITIONS = [
        'confirm' => [['requested', 'waitlisted'], 'confirmed'],
        'contact' => [['interested'], 'contacted'],
        'decline' => [['requested', 'interested', 'waitlisted'], 'declined'],
        'cancel' => [['requested', 'interested', 'contacted', 'waitlisted', 'confirmed'], 'cancelled'],
    ];

    private function rows(Tenant $tenant): Builder
    {
        return DanceRegistration::query()->where('tenant_id', $tenant->id);
    }

    public function registrations(Tenant $tenant, ?User $user = null): array
    {
        return $this->rows($tenant)->when($user, fn ($q) => $q->where('user_id', $user->id))
            ->latest()->orderByDesc('id')->get()->map(fn (DanceRegistration $r) => $r->forPortal())->all();
    }

    private function camp(string $program, ?string $stored, ?string $deadline): array
    {
        $start = $stored ?? DanceCatalog::defaultCampDate($program);
        $today = CarbonImmutable::today(self::TIME_ZONE)->toDateString();

        return [
            'programId' => $program, 'startDate' => $start, 'deadline' => $deadline,
            'open' => $start !== null && ($deadline === null || $today <= $deadline),
        ];
    }

    public function availability(Tenant $tenant): array
    {
        $dates = DB::table('dance_program_schedules')->where('tenant_id', $tenant->id)->get(['program_id', 'start_date', 'registration_deadline'])->keyBy('program_id');
        $occupied = $this->rows($tenant)->where('program_id', DanceCatalog::TUESDAY)
            ->whereIn('status', ['requested', 'confirmed'])->groupBy('session_id')->selectRaw('session_id, count(*) as occupied')->pluck('occupied', 'session_id');
        $sessions = array_map(fn ($session) => $session + [
            'capacity' => DanceCatalog::CAPACITY, 'available' => max(0, DanceCatalog::CAPACITY - (int) $occupied->get($session['id'], 0)),
        ], DanceCatalog::sessions());

        return ['sessions' => $sessions, 'camps' => array_map(fn ($id) => $this->camp($id, $dates->get($id)?->start_date, $dates->get($id)?->registration_deadline), DanceCatalog::campIds())];
    }

    /** Serialize mutations for this offering, including the very first family booking. */
    private function lockProgram(Tenant $tenant, string $program): object
    {
        $query = DB::table('dance_program_schedules')->where('tenant_id', $tenant->id)->where('program_id', $program);
        DB::table('dance_program_schedules')->upsert(
            [['tenant_id' => $tenant->id, 'program_id' => $program]], ['tenant_id', 'program_id'], ['program_id']
        );

        return $query->lockForUpdate()->firstOrFail();
    }

    public function setCamp(Tenant $tenant, array $changes): array
    {
        $program = $changes['programId'];
        $date = $changes['startDate'];
        abort_unless(in_array($program, DanceCatalog::campIds(), true), 422, 'Choose a seasonal camp.');
        if ($date === null && DanceCatalog::defaultCampDate($program) !== null) {
            throw ValidationException::withMessages(['startDate' => 'This Christmas camp has a published date. Choose a new date to reschedule it.']);
        }

        return DB::transaction(function () use ($tenant, $program, $date, $changes) {
            $schedule = $this->lockProgram($tenant, $program);
            $deadline = array_key_exists('deadline', $changes) ? $changes['deadline'] : ($date ? $schedule->registration_deadline : null);
            if ($deadline !== null && $date === null) {
                throw ValidationException::withMessages(['deadline' => 'Publish a camp start date before setting a registration cutoff.']);
            }
            DB::table('dance_program_schedules')->where('tenant_id', $tenant->id)->where('id', $schedule->id)
                ->update(['start_date' => $date, 'registration_deadline' => $deadline]);

            return $this->camp($program, $date, $deadline);
        }, 3);
    }

    public function create(Tenant $tenant, User $user, array $data): array
    {
        $program = collect(DanceCatalog::programs())->firstWhere('id', $data['programId']);
        abort_unless($program, 422, 'Choose a studio program.');
        $sessionId = $data['sessionId'] ?? '';
        $tuesday = $program['id'] === DanceCatalog::TUESDAY;
        $session = collect(DanceCatalog::sessions())->firstWhere('id', $sessionId);
        if ($tuesday ? ! $session : $sessionId !== '') {
            throw ValidationException::withMessages(['sessionId' => 'Choose a session offered for this program.']);
        }
        $ageBand = $session ?: $program;
        $dancers = [];
        foreach ($data['dancers'] as $dancer) {
            $age = (int) $dancer['age'];
            if ($age < ($ageBand['minimumAge'] ?? 0) || $age > ($ageBand['maximumAge'] ?? 120)) {
                throw ValidationException::withMessages(['dancers' => 'Choose a class that matches each dancer’s age.']);
            }
            $dancers[] = ['name' => trim($dancer['name']), 'age' => $age];
        }

        return DB::transaction(function () use ($tenant, $user, $program, $sessionId, $dancers, $data, $tuesday) {
            $id = $program['id'];
            $schedule = $this->lockProgram($tenant, $id);
            $date = null;
            $status = $program['kind'] === 'interest' ? 'interested' : 'requested';
            if (in_array($id, DanceCatalog::campIds(), true)) {
                $camp = $this->camp($id, $schedule->start_date, $schedule->registration_deadline);
                $date = $camp['startDate'];
                abort_if(($data['campStartDate'] ?? null) !== $date, 409, 'The camp schedule has changed. Refresh the form to see the current date.');
                abort_if($date && ! $camp['open'], 409, 'Registration for this camp has closed.');
                $status = $date ? 'requested' : 'interested';
            }
            $key = hash('sha256', implode('|', [$user->id, $id, $sessionId, $date]));
            abort_if($this->rows($tenant)->where('active_key', $key)->exists(), 409, 'Your family already has an active sign-up for this class.');
            if ($tuesday && $this->occupied($tenant, $sessionId) >= DanceCatalog::CAPACITY) {
                $status = 'waitlisted';
            }
            // Resolve a known adult customer from this business without enrolling dancers in marketing.
            $matches = MarketingProfile::query()->forTenantId($tenant->id)->where('normalized_email', strtolower(trim($user->email)))->get();
            $customer = app(CanonicalMarketingProfileResolver::class)->oneCanonical($matches, $tenant->id);
            $record = DanceRegistration::query()->create([
                'tenant_id' => $tenant->id, 'user_id' => $user->id, 'marketing_profile_id' => $customer?->id,
                'program_id' => $id, 'session_id' => $sessionId, 'camp_start_date' => $date,
                'status' => $status, 'active_key' => $key,
                'family_details' => ['parentName' => trim($data['parentName']), 'phone' => trim($data['phone']), 'email' => $user->email, 'dancers' => $dancers],
            ]);

            return $record->forPortal();
        }, 3);
    }

    private function occupied(Tenant $tenant, string $session): int
    {
        return $this->rows($tenant)->where('program_id', DanceCatalog::TUESDAY)->where('session_id', $session)
            ->whereIn('status', ['requested', 'confirmed'])->count();
    }

    public function change(Tenant $tenant, string $id, string $action, ?User $family = null): array
    {
        abort_unless(isset(self::TRANSITIONS[$action]) && (! $family || $action === 'cancel'), 422, 'Choose an available registration action.');
        $scope = $this->rows($tenant)->when($family, fn ($q) => $q->where('user_id', $family->id))->whereKey($id);
        $program = (clone $scope)->value('program_id');
        abort_unless($program, 404);

        return DB::transaction(function () use ($tenant, $program, $scope, $action) {
            $this->lockProgram($tenant, $program);
            $registration = $scope->lockForUpdate()->firstOrFail();
            [$from, $to] = self::TRANSITIONS[$action];
            if ($registration->status !== $to) {
                abort_unless(in_array($registration->status, $from, true), 409, 'Refresh the portal to see the latest status.');
                if ($action === 'confirm' && $registration->status === 'waitlisted') {
                    abort_if($this->occupied($tenant, $registration->session_id) >= DanceCatalog::CAPACITY, 409, 'A place must open before this family can be confirmed.');
                }
                $registration->status = $to;
                if (in_array($to, ['declined', 'cancelled'], true)) {
                    $registration->active_key = null;
                }
                $registration->save();
            }

            return $registration->forPortal();
        }, 3);
    }

    public function familyAccess(Tenant $tenant): array
    {
        return DB::table('dance_family_access')->where('tenant_id', $tenant->id)->orderBy('email')
            ->get(['email'])->map(fn ($row) => ['email' => $row->email])->all();
    }

    public function setFamilyAccess(Tenant $tenant, string $email, string $action): void
    {
        $record = ['tenant_id' => $tenant->id, 'email' => strtolower(trim($email))];
        if ($action === 'grant') {
            DB::table('dance_family_access')->insertOrIgnore($record);
        } else {
            DB::table('dance_family_access')->where($record)->delete();
        }
    }
}
