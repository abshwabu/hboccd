<?php

namespace App\Modules\Fleet\Services;

use App\Modules\Fleet\Contracts\FleetIncidentServiceContract;
use App\Modules\Fleet\Models\Incident;
use App\Modules\Fleet\Models\Vehicle;
use App\Support\Rounding;
use DomainException;

class FleetIncidentService implements FleetIncidentServiceContract
{
    public function recordIncident(Vehicle $vehicle, array $data): Incident
    {
        $type = $data['type'];
        if (! in_array($type, Incident::TYPES, true)) {
            throw new DomainException("Invalid incident type [{$type}].");
        }

        if (in_array($type, [Incident::TYPE_ACCIDENT, Incident::TYPE_THEFT], true) && empty($data['police_report_ref'])) {
            throw new DomainException("Incident of type [{$type}] requires a police_report_ref.");
        }

        /** @var Incident $incident */
        $incident = Incident::withoutGlobalScopes()->create([
            'branch_id' => $vehicle->branch_id,
            'vehicle_id' => $vehicle->id,
            'trip_id' => $data['trip_id'] ?? null,
            'trip_incident_id' => $data['trip_incident_id'] ?? null,
            'type' => $type,
            'occurred_at' => $data['occurred_at'],
            'location' => $data['location'],
            'description' => $data['description'],
            'police_report_ref' => $data['police_report_ref'] ?? null,
            'insurance_claim_ref' => $data['insurance_claim_ref'] ?? null,
            'insurance_claim_status' => $data['insurance_claim_status'] ?? 'none',
            'estimated_loss' => (string) Rounding::money($data['estimated_loss'] ?? '0.00'),
            'photos' => $data['photos'] ?? [],
            'supervisor_id' => $data['supervisor_id'] ?? null,
        ]);

        return $incident;
    }
}
