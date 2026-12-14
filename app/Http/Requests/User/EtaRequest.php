<?php

namespace App\Http\Requests\User;

use App\Http\Requests\BaseRequest;
use App\Rules\Coordinate;

class EtaRequest extends BaseRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'pick_lat'  => ['required', Coordinate::lat()],
            'pick_lng'  => ['required', Coordinate::lng()],
            // Optional, but strictly validated whenever present; a drop needs both coordinates.
            'drop_lat'  => ['nullable', 'required_with:drop_lng', Coordinate::lat()],
            'drop_lng'  => ['nullable', 'required_with:drop_lat', Coordinate::lng()],
            'vehicle_type'=>'sometimes|required|uuid|exists:zone_types,id',
            'ride_type'=>'sometimes|required|in:1',
            'drivers'=>'sometimes|required',
            // 'promo_code'=>'sometimes|required|exists:promo,code',
        ];
    }
}

