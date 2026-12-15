<?php

namespace App\Http\Requests\Request;

use App\Http\Requests\BaseRequest;
use App\Rules\Coordinate;

class DriverEndRequest extends BaseRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'request_id'=>'required|exists:requests,id',
            'distance'=>'required|double',
            'drop_lat'=>['required', Coordinate::lat()],
            'drop_lng'=>['required', Coordinate::lng()],
            'drop_address'=>'required'
        ];
    }
}
