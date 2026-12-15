<?php

namespace App\Modules\Fleet\Contracts;

use App\Modules\Fleet\Models\Incident;
use App\Modules\Fleet\Models\Vehicle;

interface FleetIncidentServiceContract
{
    /**
     * @param  array{
     *     trip_id?: ?int,
     *     trip_incident_id?: ?int,
     *     type: string,
     *     occurred_at: string,
     *     location: string,
     *     description: string,
     *     police_report_ref?: ?string,
     *     insurance_claim_ref?: ?string,
     *     insurance_claim_status?: string,
     *     estimated_loss?: string,
     *     photos?: list<string>,
     *     supervisor_id?: ?int,
     * }  $data
     */
    public function recordIncident(Vehicle $vehicle, array $data): Incident;
}
