<?php

namespace App\Services;

use App\Models\Appointment;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class ResourceScheduleService
{
    /**
     * Find an overlapping booking on the same room/machine.
     * Cancelled / no-show slots do not block the calendar.
     */
    public function findConflict(
        int $resourceId,
        Carbon|string $scheduledAt,
        int $durationMinutes,
        ?int $ignoreAppointmentId = null
    ): ?Appointment {
        $start = Carbon::parse($scheduledAt);
        $end = $start->copy()->addMinutes(max(1, $durationMinutes));

        $candidates = Appointment::query()
            ->with(['patient:id,first_name,last_name,patient_id', 'test:id,test_name'])
            ->where('resource_id', $resourceId)
            ->whereNotIn('status', ['cancelled', 'no-show'])
            ->when($ignoreAppointmentId, fn ($q) => $q->where('id', '!=', $ignoreAppointmentId))
            // Same calendar day window first (cheap filter), then precise overlap in PHP.
            ->whereDate('scheduled_at', $start->toDateString())
            ->orderBy('scheduled_at')
            ->get();

        foreach ($candidates as $appt) {
            $otherStart = Carbon::parse($appt->scheduled_at);
            $otherEnd = $otherStart->copy()->addMinutes(max(1, (int) $appt->duration));

            if ($start->lt($otherEnd) && $end->gt($otherStart)) {
                return $appt;
            }
        }

        return null;
    }

    public function conflictMessage(Appointment $conflict): string
    {
        $patient = trim(($conflict->patient->first_name ?? '') . ' ' . ($conflict->patient->last_name ?? ''));
        $when = Carbon::parse($conflict->scheduled_at)->format('H:i');
        $label = $patient !== '' ? $patient : ('Appointment #' . $conflict->id);

        return "Resource already booked at {$when} ({$label}, {$conflict->duration} min). Choose another time or room.";
    }

    /**
     * Day board: appointments for a date grouped by resource (unassigned last).
     */
    public function dayBoard(?string $date = null, ?int $resourceId = null): Collection
    {
        $day = $date ? Carbon::parse($date)->toDateString() : now()->toDateString();

        $appointments = Appointment::query()
            ->with([
                'patient:id,first_name,last_name,patient_id',
                'test:id,test_name,service_type',
                'resource:id,name,resource_type,modality,location',
            ])
            ->whereDate('scheduled_at', $day)
            ->whereNotIn('status', ['cancelled'])
            ->when($resourceId, fn ($q) => $q->where('resource_id', $resourceId))
            ->orderBy('scheduled_at')
            ->get();

        return $appointments->groupBy(function (Appointment $a) {
            return $a->resource_id ? (string) $a->resource_id : 'unassigned';
        });
    }
}
