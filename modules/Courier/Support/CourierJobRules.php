<?php

namespace Modules\Courier\Support;

/**
 * Validation rules for the stops/parcels of a courier job, shared by the dispatcher form and the
 * customer app so both accept exactly the same shape.
 */
class CourierJobRules
{
    /** @return array<string, list<string>> */
    public static function stopsAndParcels(): array
    {
        return [
            'stops' => ['required', 'array', 'min:2'],
            'stops.*.type' => ['required', 'in:pickup,dropoff'],
            'stops.*.address' => ['required', 'string', 'max:500'],
            'stops.*.latitude' => ['required', 'numeric', 'between:-90,90'],
            'stops.*.longitude' => ['required', 'numeric', 'between:-180,180'],
            'stops.*.contact_name' => ['nullable', 'string', 'max:120'],
            'stops.*.contact_mobile' => ['nullable', 'string', 'max:20'],
            'stops.*.instructions' => ['nullable', 'string', 'max:500'],
            'stops.*.cod_amount' => ['nullable', 'numeric', 'min:0'],
            'parcels' => ['required', 'array', 'min:1'],
            'parcels.*.pickup_index' => ['required', 'integer', 'min:0'],
            'parcels.*.dropoff_index' => ['required', 'integer', 'min:0'],
            'parcels.*.size_tier_id' => ['nullable', 'integer'],
            'parcels.*.category_id' => ['nullable', 'integer'],
            'parcels.*.description' => ['nullable', 'string', 'max:255'],
            'parcels.*.weight_kg' => ['nullable', 'numeric', 'min:0'],
            'parcels.*.length_cm' => ['nullable', 'integer', 'min:0'],
            'parcels.*.width_cm' => ['nullable', 'integer', 'min:0'],
            'parcels.*.height_cm' => ['nullable', 'integer', 'min:0'],
            'parcels.*.declared_value' => ['nullable', 'numeric', 'min:0'],
            'parcels.*.is_fragile' => ['boolean'],
        ];
    }
}
