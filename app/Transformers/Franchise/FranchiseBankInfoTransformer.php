<?php

namespace App\Transformers\Franchise;

use App\Transformers\Transformer;
use App\Models\Payment\FranchiseBankInfo;

class FranchiseBankInfoTransformer extends Transformer
{
    /**
     * Resources that can be included if requested.
     *
     * @var array
     */
    protected array $availableIncludes = [

    ];

    /**
     * A Fractal transformer.
     *
     * @return array
     */
    public function transform(FranchiseBankInfo $franchiseBankInfo)
    {
        // dd($driverBankInfo->bankInfo);

        $params = [
            'id' => $franchiseBankInfo->id,
            'method_id' => $franchiseBankInfo->method_id,
            'field_id' => $franchiseBankInfo->field_id,
            'franchise_id' => $franchiseBankInfo->driver_id,
            'value' => $franchiseBankInfo->value,
        ];

        return $params;
    }
}
