<?php

namespace App\Transformer;

use League\Fractal\TransformerAbstract;
use App\StatusMapping;

class OrderShowTransformer extends TransformerAbstract
{

    public function transform($consignment)
    {
        $status = array();
        $i = 0;
        foreach ($consignment->order_updates->sortByDesc('created_at') as $update) {
            $res = StatusMapping::where('dp_status', 'like', '%' . $update->remarks . '%')->first();
            if ($res) {
                $cur_status = $res->our_status;
                $code = $res->our_codes;
            } else {
                $cur_status = "Others";
                $code = 'OTH';
            }

            $rmrks = $update->remarks;

            if (strpos($update->remarks, 'Nimbus Post - ') !== false) {
                $rmrks = str_replace("Nimbus Post - ", "", $update->remarks);
            }

            if (strpos($update->remarks, 'Delhivery ') !== false) {
                $rmrks = str_replace("Delhivery ", "", $update->remarks);
            }

            if ($update->current_status == 'Booked') {
                $rmrks = 'Order booked';
            }

            $status[$i]['status'] = $cur_status;
            $status[$i]['status_code'] = $code;
            $status[$i]['remarks'] = $rmrks;
            $status[$i]['location'] = $update->location;
            $status[$i]['date'] = $update->created_at->format('Y-m-d g:i A');
            $i++;
        }
        //print_r($status);die;

        $res = StatusMapping::where('dp_status', 'like', '%' . $consignment->remarks . '%')->first();
        if ($res) {
            $cur_status = $res->our_status;
            $code = $res->our_codes;
        } else {
            $cur_status = "Others";
            $code = 'OTH';
        }

        if (strpos($consignment->remarks, 'Nimbus Post - ') !== false) {
            $rmrks = str_replace("Nimbus Post - ", "", $consignment->remarks);
        } else {
            $rmrks = $consignment->remarks;
        }

        return [
            'awb' => $consignment->awb,
            'order_id' => $consignment->order_id,
            'customer_name' => $consignment->customer_name,
            'current_status' => $cur_status,
            'status_code' => $code,
            'remarks' => $rmrks,
            'last_updated_at' => $consignment->updated_at->toDateTimeString(),
            'history' => $status,
        ];
    }
}
