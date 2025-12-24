<?php

namespace App\Transformer;

use League\Fractal\TransformerAbstract;

class OrderTransformer extends TransformerAbstract
{

    public function transform($consignment)
    {
        return [
            'awb' => $consignment->awb,
            'status' => "Success",
            'message' => "Data Successfully Inserted"
        ];
    }
}
