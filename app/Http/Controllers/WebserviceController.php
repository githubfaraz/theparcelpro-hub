<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Http\Requests;
use EllipseSynergie\ApiResponse\Contracts\Response;
use App\Consignment;
use App\ConsignmentUpdate;
use App\Order;
use App\OrderUpdate;
use App\NdrClientUpdate;
use App\Transformer\ConsignmentTransformer;
use App\Transformer\OrderTransformer;
use App\Transformer\Consignment1MGTransformer;
use App\Transformer\ConsignmentShowTransformer;
use App\Transformer\OrderShowTransformer;
use App\Transformer\ConsignmentShowStatusTransformer;
use App\Transformer\ConsignmentShowHistoryTransformer;
use App\Transformer\ConsignmentUpdateTransformer;
use App\Transformer\ReverseConsignmentTransformer;
use App\Transformer\ConsignmentClubFactoryTransformer;
use App\Transformer\PincodeTransformer;
use App\Transformer\NdrClientUpdateTransformer;
use App\ReverseConsignment;
use App\ReverseConsignmentUpdate;
use App\BranchPincode;
use App\CityCode;
use App\ServiceablePincode;
use App\Transformer\DoPickupTransformer;
use App\Transformer\PincodeTatTransformer;
use App\ReadyToPickup;
use App\BranchPincodeTat;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\File;

use Excel;
use Auth;
use DB;
use App\User;
use Illuminate\Support\Facades\Input;

class WebserviceController extends Controller
{
    protected $respose;

    public function __construct(Response $response)
    {
        $this->response = $response;
    }

    public function index(Request $request)
    {
        //Get all task
        if ($request->has('awb')) {
            $consignments = Consignment::where('awb', $request->input('awb'))->first();
            // Return a collection of $task with pagination
            if (!$consignments) {
                return $this->response->errorNotFound('Consignment Not Found');
            }
            return $this->response->withItem($consignments, new ConsignmentTransformer());
        } else
            return $this->response->errorNotFound('AWB Number Required');
    }

    public function show($id)
    {
        //Get the task
        $consignment = Consignment::find($id);
        if (!$consignment) {
            return $this->response->errorNotFound('Consignment Not Found');
        }
        // Return a single task
        return $this->response->withItem($consignment, new ConsignmentTransformer());
    }

    public function showAwb($awb)
    {
        //Get the task
        $consignment = Consignment::select('id', 'awb', 'order_id', 'customer_name', 'payment_mode', 'collectable_value', 'item_description', 'consignee', 'consignee_address', 'destination_city', 'pincode', 'state', 'mobile', 'current_status', 'remarks', 'no_of_attempts', 'updated_at', 'last_updated_by', 'price', 'branch', 'delivered_date_time')->where('awb', $awb)->with(
            array(
                'consignment_updates' => function ($query) {
                    $query->select('consignment_id', 'current_status', 'last_updated_by', 'remarks', 'location', 'created_at');
                }
            )
        )->first();
        if (!$consignment) {
            return $this->response->errorNotFound('Consignment Not Found');
        }
        // Return a single task
        return $this->response->withItem($consignment, new ConsignmentShowTransformer());
    }

    public function showOrder($awb)
    {
        //Get the task
        $consignment = Order::where('awb', $awb)->with(
            array(
                'order_updates' => function ($query) {
                    $query->select('order_id', 'current_status', 'last_updated_by', 'remarks', 'location', 'created_at');
                }
            )
        )->first();
        if (!$consignment) {
            return $this->response->errorNotFound('Order Not Found');
        }
        // Return a single task
        return $this->response->withItem($consignment, new OrderShowTransformer());
    }

    public function fetchAwb($awb)
    {
        //Get the task
        $date_from = \Carbon\Carbon::today()->toDateString();
        $MyDateCarbon = \Carbon\Carbon::parse($date_from);
        $date_from = $MyDateCarbon->subDays(3)->toDateString();

        $consignment = Consignment::select('id', 'awb', 'order_id', 'customer_name', 'payment_mode', 'collectable_value', 'item_description', 'consignee', 'consignee_address', 'destination_city', 'pincode', 'state', 'mobile', 'current_status', 'remarks', 'no_of_attempts', 'updated_at', 'last_updated_by', 'price', 'branch', 'delivered_date_time')->where('awb', $awb)->where('customer_name', 'like', '1MG')->whereDate('updated_at', '>=', $date_from)->first();
        if (!$consignment) {
            return $this->response->errorNotFound('Consignment Not Found');
        }
        // Return a single task
        return $this->response->withItem($consignment, new ConsignmentShowStatusTransformer());
    }

    public function fetchAwbHistory($awb)
    {
        $date_from = \Carbon\Carbon::today()->toDateString();
        $MyDateCarbon = \Carbon\Carbon::parse($date_from);
        $date_from = $MyDateCarbon->subDays(10)->toDateString();
        $consignment = Consignment::select('id', 'awb', 'order_id', 'current_status')->where('awb', $awb)->where('customer_name', 'like', '1MG')->with(
            array(
                'consignment_updates' => function ($query) {
                    $query->select('consignment_id', 'current_status', 'remarks', 'location', 'created_at');
                }
            )
        )->first();
        //return "done";
        foreach ($consignment->consignment_updates as $v) {
            unset($v['consignment_id']);
        }

        if (!$consignment) {
            return $this->response->errorNotFound('Consignment Not Found');
        }
        // Return a single task
        return $this->response->withItem($consignment, new ConsignmentShowHistoryTransformer());
    }

    public function multiSearch(request $request)
    {
        //Get the task
        $awb = $request->input('awb') ? implode(',', $request->input('awb')) : "";
        //DB::enableQueryLog();
        $consignment = Consignment::whereIn('awb', explode(',', $awb))->with('consignment_updates')->get();
        //dd(DB::getQueryLog());
        //print_r($consignment);exit;
        if (!$consignment) {
            return $this->response->errorNotFound('Consignment Not Found');
        }
        // Return a single task
        return $this->response->withCollection($consignment, new ConsignmentShowTransformer());
    }

    public function multiTrack(request $request)
    {
        //Get the task
        //print_r($request->input('awb'));die;
        if (!isset($request->awb))
            return $this->response->errorWrongArgs('Invalid Arguments.');
        $awb = $request->input('awb') ? explode('~', $request->input('awb')) : "";
        //print_r($awb);die;
        //DB::enableQueryLog();
        if (isset($request->cust_code))
            $consignment = Consignment::whereIn('awb', $awb)->where('customer_name', $request->input('cust_code'))->with('consignment_updates')->orderBy('updated_at', 'desc')->get();
        else
            $consignment = Consignment::whereIn('awb', $awb)->with('consignment_updates')->orderBy('updated_at', 'desc')->get();

        //dd(DB::getQueryLog());
        //print_r($consignment);exit;
        if (!$consignment) {
            return $this->response->errorNotFound('Consignment Not Found.');
        }
        // Return a single task
        // return $this->response->withCollecteion($consignment, new  ConsignmentShowTransformer());
        return $this->response->withCollection($consignment, new ConsignmentShowTransformer());
    }


    public function destroy($id)
    {
        //Get the task
        $consignment = Consignment::find($id);
        if (!$consignment) {
            return $this->response->errorNotFound('Consignment Not Found');
        }

        if ($consignment->delete()) {
            return $this->response->withItem($consignment, new ConsignmentTransformer());
        } else {
            return $this->response->errorInternalError('Could not delete a Consignment');
        }
    }

    public function store(Request $request)
    {
        //return "done";
        //echo "<pre>"; print_r($_REQUEST); die;
        if (trim($request->pickup_location_pincode) == '400050') {
            // Modify the customer_code
            $request->merge(['customer_code' => 'hssapl-mumbai']);
        } elseif(trim($request->pickup_location_pincode) == '560038') {
           // Modify the customer_code
            $request->merge(['customer_code' => 'hssapl-bangalore']); 
        }
        $validator = \Validator::make(
            $request->all(),

            [
                //'awb' => 'bail|required|unique:consignments,awb',
            ],
            [
                'awb.unique' => 'Duplicate AWB.',
                'awb.required' => 'AWB is required.'
            ]

        );

        // then, if it fails, return the error messages in JSON format
        if ($validator->fails()) {
            return response()->json($validator->messages(), 200);
        }



        $cust_code = User::where('username', 'like', strtoupper(trim($request->customer_code)))->where('is_active', 1)->first();
        if (!$cust_code) {
            $err = "Wrong Customer Code";
            return $this->response->errorInternalError($err);
        }

        if (isset($_REQUEST['api_key']) && $_REQUEST['api_key'] != '') {

            //$api_key = Consignment::where('api_key',$_REQUEST['api_key'])->first();

            if (trim($request->input('api_key')) == '1n7xJH1tsfg55J433X6H') {
                $consignment = new Consignment;
            } else {
                return $this->response->errorNotFound('Invalid API Key');
            }
        } else {

            return $this->response->errorNotFound('API Key Required');
        }

        if (trim($request->awb) == '') {
            $c_code = strtoupper(trim($request->customer_code));
            //substr($s, 0, 3);
            $p_mode = strtolower(trim($request->payment_mode)) == 'cod' ? 'C' : 'P';
            //$res = User::where('username', 'like', $c_code)->first();

            $a_counter = $cust_code->awb_counter + 1;
            $counter = str_pad($a_counter, 8, "0", STR_PAD_LEFT);
            if (trim($request->pickup_location_pincode) == '400050') {
                // Modify the customer_code
                $autoawb = 'HSM' . $p_mode . $counter;
            } elseif(trim($request->pickup_location_pincode) == '560038') {
               // Modify the customer_code
                $autoawb = 'HSB' . $p_mode . $counter; 
            } else {
                $autoawb = substr($c_code, 0, 2) . $p_mode . $counter;
            }
            
            //return $awb;
            $cust_code->updateUntouched([
                'awb_counter' => $a_counter
            ]);
            //return $c_code . $p_mode;
        } else {
            $autoawb = trim($request->awb);
        }

        if (trim($request->input('api_key')) == 'c41c30a32ee11f6e514e' || trim($request->input('api_key')) == 'Ke39sqMoK9Fhk2jwi5Id') {
            if (!isset($request->vol_weight) || $request->vol_weight == '')
                return $this->response->errorNotFound('Volumetric Weight is required.');
            else
                $vol_wt = trim($request->vol_weight);
        }

        if (!isset($request->customer_code) || $request->customer_code == '')
            return $this->response->errorNotFound('Customer Code is required.');

        if (strtolower(trim($request->customer_code)) == 'nykaafashion') {
            if (!isset($request->pickup_location_name) || $request->pickup_location_name == '')
                return $this->response->errorNotFound('Pickup Location Name is required.');

            if (!isset($request->pickup_location_address) || $request->pickup_location_address == '')
                return $this->response->errorNotFound('Pickup Location Address is required.');

            if (!isset($request->pickup_location_contact_number) || $request->pickup_location_contact_number == '')
                return $this->response->errorNotFound('Pickup Location Contact Number is required.');

            if (!isset($request->pickup_location_city) || $request->pickup_location_city == '')
                return $this->response->errorNotFound('Pickup Location City is required.');

            if (!isset($request->pickup_location_pincode) || $request->pickup_location_pincode == '')
                return $this->response->errorNotFound('Pickup Location Pincode is required.');

            $consignment->pickup_location_name = trim($request->input('pickup_location_name'));
            $consignment->pickup_location_contact_number = trim($request->input('pickup_location_contact_number'));
            $consignment->pickup_location_address = trim($request->input('pickup_location_address'));
            $consignment->pickup_location_city = trim($request->input('pickup_location_city'));
            $consignment->pickup_location_pincode = trim($request->input('pickup_location_pincode'));
        }

        if (strtolower(trim($request->customer_code)) == 'nyka' || strtolower(trim($request->customer_code)) == 'nykaafashion') {
            if (!isset($request->otp_required) || $request->otp_required == '')
                return $this->response->errorNotFound('OTP Required field is required.');

            if ($request->otp_required == '1') {
                if (!isset($request->otp) || $request->otp == '')
                    return $this->response->errorNotFound('OTP is required.');
                $otp = trim($request->otp);
            } else
                $otp = null;

            $consignment->otp = $otp;
        }

        $awb = trim($request->input('awb')); //die;

        $pincode = trim($request->input('consignee_pincode'));
        if (isset($awb) && !empty($awb))
            $check_branch = BranchPincode::where('pincode', $pincode)->first();


        if (isset($check_branch)) {
            $check_branch = trim($check_branch->branch);

            if ($check_branch == '' || $check_branch == 'ODA') {
                //return $this->response->errorInternalError('Error. Pincode not found.');
                $check_branch = 'TBA';
            }
        } else {
            //return $this->response->errorInternalError('Error. Pincode not found.');
            $check_branch = 'TBA';
        }

        $pymt_mode = strtolower(trim($request->input('payment_mode')));

        if ($pymt_mode !== 'cod') {
            if ($pymt_mode !== 'prepaid') {
                $err = "Payment mode field must contain Prepaid or COD only";
                return $this->response->errorInternalError($err);
            }
        }


        if (trim($request->input('payment_mode')) == 'COD' && trim($request->input('cod_amount')) <= 0 || trim($request->input('payment_mode')) == 'COD' && trim($request->input('cod_amount')) == null || trim($request->input('payment_mode')) == 'COD' && trim($request->input('cod_amount')) == '') {

            $err = "COD amount field cannot be blank or 0";
            return $this->response->errorInternalError($err);
        } elseif (trim($request->input('box_weightkgs')) <= 0 || trim($request->input('box_weightkgs')) == '' || trim($request->input('box_weightkgs')) == null) {
            $err = "box_weightkgs field cannot be blank or 0";
            return $this->response->errorInternalError($err);
        }

        //$consignment->id = $request->input('consignment_id');
        $consignment->awb = $autoawb;
        $consignment->data_received_date = \Carbon\Carbon::now()->toDateString();
        $consignment->order_id = trim($request->input('shippers_reference_number'));
        $consignment->customer_name = strtoupper(trim($request->input('customer_code')));
        $consignment->collectable_value = (strtolower(trim($request->input('payment_mode'))) == "prepaid") ? '0' : trim($request->input('cod_amount'));
        $consignment->payment_mode = (strtolower(trim($request->input('payment_mode'))) == "prepaid") ? 'Prepaid' : 'COD';
        $consignment->item_description = trim($request->input('content_description'));

        if (trim($request->input('consignee_name')) == null || trim($request->input('consignee_name')) == '') {

            $err = "Consignee field cannot be blank.";
            return $this->response->errorInternalError($err);
        } else
            $consignment->consignee = trim($request->input('consignee_name'));

        if ($request->input('consignee_address_line_1') == null || $request->input('consignee_address_line_1') == '') {

            $err = "Consignee Address cannot be blank.";
            return $this->response->errorInternalError($err);
        } else {
            $consignment->consignee_address = $request->input('consignee_address_line_1') . '' . $request->input('consignee_address_line_2') . ' ' . $request->input('consignee_address_line_3') . ' ' . $request->input('consignee_address_line_4');
        }

        $consignment->destination_city = trim($request->input('consignee_city'));
        $consignment->pincode = trim($request->input('consignee_pincode'));
        $consignment->state = '';
        $consignment->mobile = trim($request->input('consignee_phone_number')) . ' / ' . trim($request->input('consignee_mobile'));
        $consignment->current_status = 'Soft Data Upload';
        $consignment->remarks = 'Soft Data Upload';
        $consignment->prev_status = '';
        $consignment->prev_sub_status = '';
        $consignment->last_updated_on = \Carbon\Carbon::now()->toDateString();
        $consignment->last_updated_by = trim($request->input('customer_code')) . ' - API';
        $consignment->pcs = trim($request->input('piece'));
        $consignment->weight = trim($request->input('box_weightkgs'));
        $consignment->price = trim($request->input('declared_value'));
        $consignment->branch = $check_branch;
        $consignment->client_vol_weight = isset($vol_wt) ? $vol_wt : null;

        if ($consignment->save()) {

            $insertedId = $consignment->id;


            ConsignmentUpdate::create([
                'consignment_id' => $insertedId,
                'last_updated_on' => \Carbon\Carbon::now()->toDateString(),
                'location' => $request->input('customer_code') . ' - Location',
                'last_updated_by' => $request->input('customer_code') . ' - API',
                'current_status' => 'Soft Data Upload',
                'remarks' => 'Soft Data Upload',
                'bag_code' => '',
                'drs_code' => ''

            ]);



            return $this->response->withItem($consignment, new ConsignmentTransformer());
        } else {
            return $this->response->errorInternalError('Could not update/create the consignment');
        }
    }

    public function addOrder(Request $request)
    {
        if (trim($request->pickup_location_pincode) == '400050' && strtolower(trim($request->customer_code)) == 'hssapl') {
            // Modify the customer_code
            $request->merge(['customer_code' => 'hssapl-mumbai']);
        } elseif(trim($request->pickup_location_pincode) == '560038' && strtolower(trim($request->customer_code)) == 'hssapl') {
           // Modify the customer_code
            $request->merge(['customer_code' => 'hssapl-bangalore']); 
        }
        $validator = \Validator::make(
            $request->all(),

            [
                'api_key' => 'bail|required',
                //'awb' => 'bail|required|unique:orders,awb',
                'order_number' => 'bail|required',
                'customer_code' => 'required',
                'cod_amount' => 'required',
                'payment_mode' => 'required',
                'content_description' => 'required',
                'consignee_name' => 'required',
                'consignee_address_line_1' => 'required',
                'consignee_pincode' => 'required|min:6|max:6|regex:/^([0-9\s\-\+\(\)]*)$/',
                'consignee_contact_number' => 'required|min:10|max:10|regex:/^([0-9\s\-\+\(\)]*)$/',
                'consignee_mobile' => 'min:10|max:10|regex:/^([0-9\s\-\+\(\)]*)$/',
                'consignee_city' => 'required',
                'consignee_state' => 'required',
                'pickup_location_name' => 'required',
                'pickup_location_contact_number' => 'required|min:10|max:10|regex:/^([0-9\s\-\+\(\)]*)$/',
                'pickup_location_address' => 'required',
                'pickup_location_city' => 'required',
                'pickup_location_state' => 'required',
                'pickup_location_pincode' => 'required|min:6|max:6|regex:/^([0-9\s\-\+\(\)]*)$/',
                'piece' => 'required',
                'package_weightkgs' => 'required',
                'package_length' => 'required',
                'package_width' => 'required',
                'package_height' => 'required',
                'declared_value' => 'required',
                //'warehouse' => 'required'
            ],
            [
                'api_key.required' => 'API Key is required',
                'awb.unique' => 'Duplicate AWB Number',
                'awb.required' => 'AWB Number is required',
                'order_number.required' => 'Order Number is required',
                'customer_code.required' => 'Customer Code is required',
                'cod_amount.required' => 'COD Amount is required',
                'payment_mode.required' => 'Payment Mode is required',
                'content_description.required' => 'Content Description is required',
                'consignee_name.required' => 'Consignee Name is required',
                'consignee_address_line_1.required' => 'Consignee Address is required',
                'consignee_pincode.required' => 'Consignee Pincode is required',
                'consignee_contact_number.required' => 'Consignee Contact Number is required',
                'consignee_city.required' => 'Consignee City is required',
                'consignee_state.required' => 'Consignee State is required',
                'pickup_location_name.required' => 'Pickup Location Name is required',
                'pickup_location_contact_number.required' => 'Pickup Contact Number is required',
                'pickup_location_address.required' => 'Pickup Address is required',
                'pickup_location_city.required' => 'Pickup City is required',
                'pickup_location_state.required' => 'Pickup State is required',
                'pickup_location_pincode.required' => 'Pickup Pincode is required',
                'piece.required' => 'Quantity is required',
                'package_weightkgs.required' => 'Weight is required',
                'package_length.required' => 'Length is required',
                'package_width.required' => 'Width is required',
                'package_height.required' => 'Height is required',
                'declared_value.required' => 'Declared Value is required',
                //'warehouse.required' => 'Warehouse is required',
            ]

        );

        // then, if it fails, return the error messages in JSON format
        if ($validator->fails()) {
            return response()->json($validator->messages(), 200);
        }

        /*
        Active client list with API keys
        ---------------------------------
        Camp India (CMPIND) - qT1FwV1wUeDtUz6uzCkl
        HSS Apparel (HSSAPL) - PNIuBqIGLNg4gEKWUXrL
        HSS Apparel Reverse (HSSREV) - qSj6BqIGLNg4gEKWIe01
        Execution Force (EXEFRC) - qSj6Df7tY2aUfZzuIe01
        Bhaane (BHAANE) - 0JcnVvczdBJhZGzIV4qo
        */

        $cust_code = User::where('username', 'like', strtoupper(trim($request->customer_code)))->where('is_active', 1)->first();
        if (!$cust_code) {
            $err = "Wrong Customer Code";
            return $this->response->errorInternalError($err);
        }
        $cust_id = $cust_code->id;

        if (trim($request->api_key) == 'qT1FwV1wUeDtUz6uzCkl' || trim($request->api_key) == 'PNIuBqIGLNg4gEKWUXrL' || trim($request->api_key) == 'qSj6Df7tY2aUfZzuIe01' || trim($request->api_key) == '0JcnVvczdBJhZGzIV4qo' || trim($request->api_key) == 'qSj6BqIGLNg4gEKWIe01') {
            $consignment = new Order;
        } else {
            return $this->response->errorNotFound('Invalid API Key');
        }

        $pymt_mode = strtolower(trim($request->payment_mode));

        if ($pymt_mode != 'reverse') {
            if ($pymt_mode !== 'cod') {
                if ($pymt_mode !== 'prepaid') {
                    $err = "Payment mode field must contain Prepaid or COD only";
                    return $this->response->errorInternalError($err);
                }
            }

            if (trim($request->payment_mode) == 'COD' && trim($request->cod_amount) <= 0 || trim($request->payment_mode) == 'COD' && trim($request->cod_amount) == null || trim($request->payment_mode) == 'COD' && trim($request->cod_amount) == '') {

                $err = "COD amount field cannot be blank or 0";
                return $this->response->errorInternalError($err);
            }

            if (trim($request->awb) == '') {
                $c_code = strtoupper(trim($request->customer_code));
                //substr($s, 0, 3);
                $p_mode = strtolower(trim($request->payment_mode)) == 'cod' ? 'C' : 'P';
                //$res = User::where('username', 'like', $c_code)->first();

                $a_counter = $cust_code->awb_counter + 1;
                $counter = str_pad($a_counter, 8, "0", STR_PAD_LEFT);

                if (trim($request->pickup_location_pincode) == '400050' && strtolower(trim($request->customer_code)) == 'hssapl-mumbai') {
                    // Modify the customer_code
                    $autoawb = 'HSM' . $p_mode . $counter;
                } elseif(trim($request->pickup_location_pincode) == '560038' && strtolower(trim($request->customer_code)) == 'hssapl-bangalore') {
                   // Modify the customer_code
                    $autoawb = 'HSB' . $p_mode . $counter; 
                } else {
                    $autoawb = substr($c_code, 0, 2) . $p_mode . $counter;
                }
                //return $awb;
                $cust_code->updateUntouched([
                    'awb_counter' => $a_counter
                ]);
                //return $c_code . $p_mode;
            } else {
                $autoawb = trim($request->awb);
            }

        } else {
            if ($pymt_mode !== 'reverse') {
                $err = "Payment mode field must contain Reverse only";
                return $this->response->errorInternalError($err);
            }
            if (trim($request->awb) == '') {
                $c_code = strtoupper(trim($request->customer_code));
                //substr($s, 0, 3);
                $p_mode = 'R';
                //$res = User::where('username', 'like', $c_code)->first();

                $a_counter = $cust_code->awb_counter + 1;
                $counter = str_pad($a_counter, 8, "0", STR_PAD_LEFT);

                $awb = substr($c_code, 0, 2) . $p_mode . $counter;
                //return $awb;
                $cust_code->updateUntouched([
                    'awb_counter' => $a_counter
                ]);
                //return $c_code . $p_mode;
            } else {
                $autoawb = trim($request->awb);
            }
        }

        if (trim($request->declared_value) <= 0) {

            $err = "Declared value field cannot be 0 or less than 0";
            return $this->response->errorInternalError($err);
        }

        if (trim($request->package_weightkgs) <= 0 || trim($request->package_weightkgs) == '' || trim($request->package_weightkgs) == null) {
            $err = "package_weightkgs field cannot be blank or 0";
            return $this->response->errorInternalError($err);
        }

        if (strpos(trim($request->package_weightkgs), ".")) {
            $err = "package_weightkgs field can only contain integer value. Decimals are not allowed";
            return $this->response->errorInternalError($err);
        }
        $consignment->awb = $autoawb;
        $consignment->delivery_partner_awb = '';
        $consignment->pickup_location_name = trim($request->pickup_location_name);
        $consignment->pickup_location_contact_number = trim($request->pickup_location_contact_number);
        $consignment->pickup_location_address = isset($request->warehouse) ? ucwords(strtolower(trim($request->warehouse))) : ucwords(strtolower(trim($request->pickup_location_address)));
        $consignment->pickup_location_city = trim($request->pickup_location_city);
        $consignment->pickup_location_pincode = trim($request->pickup_location_pincode);
        $consignment->pickup_location_state = trim($request->pickup_location_state);
        $consignment->length = trim($request->package_length);
        $consignment->width = trim($request->package_width);
        $consignment->height = trim($request->package_height);
        $consignment->order_id = trim($request->order_number);
        $consignment->customer_name = strtoupper(trim($request->customer_code));
        $consignment->collectable_value = (strtolower(trim($request->payment_mode)) == "prepaid") ? '0' : trim($request->cod_amount);
        if (strtolower(trim($request->payment_mode)) == "reverse") {
            $consignment->payment_mode = 'Reverse';
        } else {
            $consignment->payment_mode = (strtolower(trim($request->payment_mode)) == "prepaid") ? 'Prepaid' : 'COD';
        }
        $consignment->item_description = trim($request->content_description);
        $consignment->consignee = trim($request->consignee_name);
        $consignment->consignee_address = $request->consignee_address_line_1 . '' . $request->consignee_address_line_2 . ' ' . $request->consignee_address_line_3 . ' ' . $request->consignee_address_line_4;
        $consignment->destination_city = trim($request->consignee_city);
        $consignment->pincode = trim($request->consignee_pincode);
        $consignment->state = trim($request->consignee_state);
        $consignment->mobile = trim($request->consignee_contact_number) . ' / ' . trim($request->consignee_alt_contact_number);
        $consignment->current_status = 'Soft Data Upload';
        $consignment->mapped_status = 'Soft Data Upload';
        $consignment->mapped_codes = 'PENP';
        $consignment->prev_status = '';
        $consignment->last_updated_on = \Carbon\Carbon::now()->toDateString();
        $consignment->last_updated_by = trim($request->customer_code) . ' - API';
        $consignment->pcs = trim($request->piece);
        $consignment->weight = trim($request->package_weightkgs);
        $consignment->price = trim($request->declared_value);
        $consignment->branch = '';
        $consignment->remarks = 'Soft Data Upload';
        $consignment->user_id = $cust_id;

        if ($consignment->save()) {

            $insertedId = $consignment->id;

            OrderUpdate::create([
                'order_id' => $insertedId,
                'location' => $request->customer_code . ' - Location',
                'last_updated_by' => $request->customer_code . ' - API',
                'current_status' => 'Soft Data Upload',
                'remarks' => 'Soft Data Upload'
            ]);

            return $this->response->withItem($consignment, new OrderTransformer());
        } else {
            return $this->response->errorInternalError('Could not update/create the order');
        }
    }

    /*Reverse Consignment Api Code*/

    public function indexReverse()
    {
        //Get all task
        $consignments = ReverseConsignment::paginate(15);
        // Return a collection of $task with pagination
        return $this->response->withPaginator($consignments, new ConsignmentTransformer());
    }

    public function showReverse($id)
    {
        //Get the task
        $consignment = ReverseConsignment::find($id);
        if (!$consignment) {
            return $this->response->errorNotFound('Consignment Not Found');
        }
        // Return a single task
        return $this->response->withItem($consignment, new ConsignmentTransformer());
    }

    public function destroyReverse($id)
    {
        //Get the task
        $consignment = ReverseConsignment::find($id);
        if (!$consignment) {
            return $this->response->errorNotFound('Consignment Not Found');
        }

        if ($consignment->delete()) {
            return $this->response->withItem($consignment, new ConsignmentTransformer());
        } else {
            return $this->response->errorInternalError('Could not delete a Consignment');
        }
    }

    public function storeReverse(Request $request)
    {
        if ($request->isMethod('put')) {
            //Get the task
            $consignment = ReverseConsignment::find($request->consignment_id);
            if (!$consignment) {
                return $this->response->errorNotFound('Consignment Not Found');
            }
        } else {

            if (isset($_REQUEST['api_key'])) {

                if ($request->input('api_key') == 'Kt4Tg0ncUnnSz2yAmm1P') {
                    $consignment = new ReverseConsignment;
                } else {
                    return $this->response->errorNotFound('Invalid API Key');
                }
            } else {

                return $this->response->errorNotFound('API Key Required');
            }
        }
        if (ReverseConsignment::where('customer_name', 'like', $request->input('customer_code'))->where('awb', 'like', $request->input('air_waybill_number'))->exists())
            return $this->response->errorNotFound('Duplicate Entry.');

        $awb = $request->input('air_waybill_number'); //die;
        $pincode = $request->input('pincode');
        if (isset($awb) && !empty($awb))
            $check_branch = BranchPincode::where('pincode', $pincode)->first();
        if (isset($check_branch)) {
            $check_branch = $check_branch->branch;
            if ($check_branch == '' || $check_branch == 'ODA')
                $check_branch = 'Other';
        } else {
            $check_branch = 'Other';
        }


        //$consignment->id = $request->input('consignment_id');
        $consignment->awb = $request->input('air_waybill_number');
        $consignment->data_received_date = \Carbon\Carbon::now()->toDateString();
        $consignment->order_number = $request->input('order_numberref_no.');
        $consignment->customer_name = $request->input('customer_code');
        $consignment->product = $request->input('product');
        $consignment->consignee = $request->input('consignee');
        $consignment->consignee_address = $request->input('consignee_address1') . '' . $request->input('consignee_address2') . ' ' . $request->input('consignee_address1');
        $consignment->destination_city = $request->input('destination_city');
        $consignment->pincode = $request->input('pincode');
        $consignment->state = $request->input('state');
        $consignment->mobile = $request->input('mobile') . ' / ' . $request->input('telephone');
        $consignment->item_description = $request->input('item_description');
        $consignment->pcs = $request->input('pieces');
        $consignment->collectable_value = $request->input('collectable_value');
        $consignment->declared_value = $request->input('declared_value');
        $consignment->actual_weight = $request->input('actual_weightg');
        $consignment->volumetric_weight = $request->input('volumetric_weightg');
        $consignment->length = $request->input('lengthcms');
        $consignment->breadth = $request->input('breadthcms');
        $consignment->height = $request->input('heightcms');
        $consignment->issue_category = $request->input('issue_category');
        $consignment->merchant_id = $request->input('merchant_id');
        $consignment->merchant_name = $request->input('merchant_name');
        $consignment->merchant_mobile = $request->input('merchant_mobile_no');
        $consignment->merchant_address = $request->input('merchant_address');
        $consignment->merchant_city = $request->input('merchant_city');
        $consignment->merchant_state = $request->input('merchant_state');
        $consignment->merchant_pincode = $request->input('merchant_pincode');
        $consignment->request_id = $request->input('reqid');
        $consignment->request_type = $request->input('requesttype');
        $consignment->reason_of_return = $request->input('reason_of_return');
        $consignment->sku = $request->input('sku');
        $consignment->brand = $request->input('brand');
        $consignment->category = $request->input('category');
        $consignment->size = $request->input('size');
        $consignment->color = $request->input('color');
        $consignment->paytm_code = $request->input('paytm_code');
        $consignment->serial_or_imei_no = $request->input('serialorimeino');
        $consignment->current_status = 'Soft Data Upload';
        $consignment->prev_status = '';
        $consignment->branch = $check_branch;
        $consignment->last_updated_on = \Carbon\Carbon::now()->toDateString();
        /*$consignment->created_at = \Carbon\Carbon::parse($request->input('shipment_datedd_mm_yyyy'));
        $consignment->updated_at = \Carbon\Carbon::parse($request->input('shipment_datedd_mm_yyyy'));*/


        if ($consignment->save()) {

            $insertedId = $consignment->id;


            ReverseConsignmentUpdate::create([
                'reverse_consignment_id' => $insertedId,
                'last_updated_on' => \Carbon\Carbon::now()->toDateString(),
                'location' => 'New Delhi',
                // 'last_updated_by' => Auth::user()->username . ' - API',
                'current_status' => 'Soft Data Upload',
                'remarks' => '',
                'bag_code' => '',
                'drs_code' => ''

            ]);



            return $this->response->withItem($consignment, new ReverseConsignmentTransformer());
        } else {
            return $this->response->errorInternalError('Could not updated/created a consignment');
        }
    }

    public function cancelConsignment(Request $request)
    {
        //echo "<pre>"; print_r($_REQUEST); die;
        //return $request->customer_code;
        //return "faraz";
        //Get the task
        //return $this->response->$request->all();
        //return $request->awb;

        //DB::enableQueryLog();
        if (!isset($request->api_key) || $request->api_key == '') {
            return $this->response->errorNotFound('API Key Required');
        }

        $valid_keys = array('1mmENvHGJ1l5lxSRaqZp', '9PnpAtXeMdhyQTNKUzVp', 'c41c30a32ee11f6e514e', 'RFyon1NTJiqsIoNRL8Zr', 'sO2FKotKz1v17LfIZz7v', 'RqD5ZeJmJQGikXJSbukx', '1n7xJH1tsfg55J433X6H');

        if (!in_array(trim($request->api_key), $valid_keys)) {
            return $this->response->errorNotFound('Invalid API Key');
        }

        //return "found";

        if (!isset($request->customer_code) || $request->customer_code == '') {
            return $this->response->withError('Customer Code Field is compulsory.', 422);
        }

        $consignment = Consignment::where('awb', trim($request->awb))->where('customer_name', trim($request->customer_code))->first();
        //dd(DB::getQueryLog());
        //print_r($consignment->toArray());die('faraz');
        if (!$consignment) {
            return $this->response->errorNotFound('Consignment Not Found');
        }

        if ($consignment->current_status == \Config::get('constants.deliveryStatus3') && $consignment->remarks == 'Order Cancelled By Client') {
            return $this->response->withError('Shipment has already been cancelled.', 422);
        }

        if ($consignment->current_status == \Config::get('constants.baggingCreated') || $consignment->current_status == \Config::get('constants.inTransit') || $consignment->current_status == \Config::get('constants.baggingCreatedHub') || $consignment->current_status == \Config::get('constants.inTransitHub') || $consignment->current_status == \Config::get('constants.outScanbranch') || $consignment->current_status == \Config::get('constants.deliveryStatus1') || $consignment->current_status == \Config::get('constants.deliveryStatus2') || $consignment->current_status == \Config::get('constants.deliveryStatus4') || $consignment->current_status == \Config::get('constants.deliveryStatus5') || $consignment->current_status == \Config::get('constants.scheduledRto') || $consignment->current_status == \Config::get('constants.rtoProcess') || $consignment->current_status == \Config::get('constants.rtoInitiated') || $consignment->current_status == \Config::get('constants.rtoInitiatedbyBranch') || $consignment->current_status == \Config::get('constants.rtoIntransittoHub') || $consignment->current_status == \Config::get('constants.rtoVerifiedbyHub') || $consignment->current_status == \Config::get('constants.rtoCompletedbyHub') || $consignment->current_status == \Config::get('constants.rtoFinalstatus') || (trim($consignment->current_status) == \Config::get('constants.deliveryStatus3') && trim($consignment->remarks) == 'Order Cancelled By Client')) {
            if (trim($consignment->current_status) == \Config::get('constants.deliveryStatus3') && trim($consignment->remarks) == 'Order Cancelled By Client')
                return $this->response->withError('Shipment already cancelled.', 422);
            else
                return $this->response->withError('Shipment cannot be cancelled at this stage.', 422);
        } else {
            ConsignmentUpdate::create([
                'consignment_id' => $consignment->id,
                'last_updated_on' => \Carbon\Carbon::now()->toDateString(),
                'location' => "Client Location",
                'last_updated_by' => trim($request->input('customer_code')) . " - API",
                'current_status' => \Config::get('constants.deliveryStatus3'),
                'remarks' => 'Order Cancelled By Client'

            ]);

            $consignment = Consignment::findorFail($consignment->id);
            $consignment->update([
                'last_updated_on' => \Carbon\Carbon::now()->toDateString(),
                'last_updated_by' => trim($request->input('customer_code')) . " - API",
                'current_status' => \Config::get('constants.deliveryStatus3'),
                'prev_status' => $consignment->current_status,
                'remarks' => 'Order Cancelled By Client',
                're_attempt' => '0'
            ]);

            return $this->response->withItem($consignment, new ConsignmentUpdateTransformer());
        }
    }


    public function uploadconsignment(Request $request)
    {
        //echo "<pre>"; print_r($_REQUEST); die;

        if (isset($_REQUEST['api_key'])) {

            if ($request->input('api_key') == 'iJiwkoRwjhWH1Dve6QLX') {
                $consignment = new Consignment;
            } else {
                return $this->response->errorNotFound('Invalid API Key');
            }
        } else {

            return $this->response->errorNotFound('API Key Required');
        }

        /*if(Consignment::where('customer_name', 'like', $request->input('customer_code'))->where('awb', 'like', $request->input('awb'))->exists())
            return $this->response->errorNotFound('Duplicate Entry.');*/

        $validator = \Validator::make(
            $request->all(),

            [
                'awb' => 'bail|required|unique:consignments,awb'
            ],
            [
                'awb.unique' => 'Duplicate AWB.',
                'awb.required' => 'AWB is required.'
            ]

        );

        // then, if it fails, return the error messages in JSON format
        if ($validator->fails()) {
            return response()->json($validator->messages(), 200);
        }

        $awb = $request->input('awb'); //die;


        $res = CityCode::where('pincode', trim($request->input('consignee_pincode')))->first();
        if ($res)
            $cityCode = $res->city_code;
        else
            $cityCode = "NA";


        $pincode = $request->input('consignee_pincode');
        if (isset($awb) && !empty($awb))
            $check_branch = BranchPincode::select('branch')->where('pincode', $pincode)->first();


        if (isset($check_branch)) {
            $check_branch = trim($check_branch->branch);
            if ($check_branch == '' || $check_branch == 'ODA') {
                $check_branch = 'TBA';
            }
        } else {
            $check_branch = 'TBA';
        }

        $consignment->awb = $request->input('awb');
        $consignment->data_received_date = \Carbon\Carbon::now()->toDateString();
        $consignment->order_id = $request->input('shippers_reference_number');
        $consignment->customer_name = strtoupper(trim($request->input('customer_code')));
        $consignment->collectable_value = ($request->input('payment_mode') == "Prepaid") ? '0' : $request->input('cod_amount');
        $consignment->payment_mode = $request->input('payment_mode');
        $consignment->item_description = $request->input('content_description');
        $consignment->consignee = $request->input('consignee_name');
        $consignment->consignee_address = $request->input('consignee_address_line_1') . '' . $request->input('consignee_address_line_2') . ' ' . $request->input('consignee_address_line_3') . ' ' . $request->input('consignee_address_line_4');
        $consignment->destination_city = $request->input('consignee_city');
        $consignment->pincode = $request->input('consignee_pincode');
        $consignment->state = '';
        $consignment->mobile = $request->input('consignee_phone_number') . ' / ' . $request->input('consignee_mobile');
        $consignment->current_status = 'Soft Data Upload';
        $consignment->prev_status = '';
        $consignment->prev_sub_status = '';
        $consignment->last_updated_on = \Carbon\Carbon::now()->toDateString();
        $consignment->last_updated_by = $request->input('customer_code') . ' - API';
        $consignment->pcs = $request->input('piece');
        $consignment->weight = $request->input('box_weightkgs');
        $consignment->price = $request->input('declared_value');
        $consignment->branch = $check_branch;
        //die("faraz");
        if ($consignment->save()) {

            $insertedId = $consignment->id;
            ConsignmentUpdate::create([
                'consignment_id' => $insertedId,
                'last_updated_on' => \Carbon\Carbon::now()->toDateString(),
                'location' => 'New Delhi',
                'last_updated_by' => $request->input('customer_code') . ' - API',
                'current_status' => 'Soft Data Upload',
                'remarks' => '',
                'bag_code' => '',
                'drs_code' => ''
            ]);

            $allDatas = [$consignment, $cityCode];
            //print_r($allDatas);die;
            return $this->response->withItem($allDatas, new Consignment1MGTransformer());
        } else {
            return $this->response->errorInternalError('Could not update/create the consignment');
        }
    }


    public function uploadConsignmentsClient(Request $request)
    {
        $data = $request->all();
        $failed = $success = $dataToPush = array();

        if (!isset($data['api_key']))
            return $this->response->errorNotFound('API Key Required.');

        if (trim($data['api_key']) != '6R13bYPzfBaVbQbtgvSm')
            return $this->response->errorUnauthorized('Invalid API Key.');

        if (!isset($data['customer_code']))
            return $this->response->errorNotFound('Customer Code Required.');

        if (isset($data['data']) && !empty($data['data'])) {
            $i = 0;
            $destinationPath = storage_path() . "/app/PUSH/";
            $filePath = $destinationPath . "countAwb" . $data['customer_code'] . ".txt";
            if (!is_dir($destinationPath)) {
                mkdir($destinationPath, 0777, true);
            }

            if (!File::exists($filePath)) {
                File::put($filePath, '0');
                $awbSeries = File::get($filePath);
            } else {
                $awbSeries = File::get($filePath);
            }

            foreach ($data['data'] as $value) {
                $errorFlag = 0;
                $i = $i + 1;
                if (array_key_exists("order_id", $value) && $value['order_id'] != '') {
                    $arr_key = trim($value['order_id']);
                    if (array_key_exists("order_description", $value)) {
                        if ($value['order_description'] == '') {
                            $failed[$arr_key]['Error_Message'][] = "Field order_description cannot be left empty.";
                            $errorFlag = 1;
                        }

                        if (strlen($value['order_description']) > 191) {
                            $failed[$arr_key]['Error_Message'][] = "Max allowed length for field order_description exceeded. It should be less than 191 characters.";
                            $errorFlag = 1;
                        }
                    } else {
                        $failed[$arr_key]['Error_Message'][] = "Field order_description is missing.";
                        $errorFlag = 1;
                    }

                    if (array_key_exists("consignee_name", $value)) {
                        if ($value['consignee_name'] == '') {
                            $failed[$arr_key]['Error_Message'][] = "Field consignee_name cannot be left empty.";
                            $errorFlag = 1;
                        }

                        if (strlen($value['consignee_name']) > 191) {
                            $failed[$arr_key]['Error_Message'][] = "Max allowed length for field consignee_name exceeded. It should be less than 191 characters.";
                            $errorFlag = 1;
                        }
                    } else {
                        $failed[$arr_key]['Error_Message'][] = "Field consignee_name is missing.";
                        $errorFlag = 1;
                    }

                    if (array_key_exists("consignee_address", $value)) {
                        if ($value['consignee_address'] == '') {
                            $failed[$arr_key]['Error_Message'][] = "Field consignee_address cannot be left empty.";
                            $errorFlag = 1;
                        }
                    } else {
                        $failed[$arr_key]['Error_Message'][] = "Field consignee_address is missing.";
                        $errorFlag = 1;
                    }

                    if (array_key_exists("destination_city", $value)) {
                        if ($value['destination_city'] == '') {
                            $failed[$arr_key]['Error_Message'][] = "Field destination_city cannot be left empty.";
                            $errorFlag = 1;
                        }

                        if (strlen($value['destination_city']) > 191) {
                            $failed[$arr_key]['Error_Message'][] = "Max allowed length for field destination_city exceeded. It should be less than 191 characters.";
                            $errorFlag = 1;
                        }
                    } else {
                        $failed[$arr_key]['Error_Message'][] = "Field destination_city is missing.";
                        $errorFlag = 1;
                    }

                    if (array_key_exists("destination_state", $value)) {
                        if ($value['destination_state'] == '') {
                            $failed[$arr_key]['Error_Message'][] = "Field destination_state cannot be left empty.";
                            $errorFlag = 1;
                        }

                        if (strlen($value['destination_state']) > 191) {
                            $failed[$arr_key]['Error_Message'][] = "Max allowed length for field destination_state exceeded. It should be less than 191 characters.";
                            $errorFlag = 1;
                        }
                    } else {
                        $failed[$arr_key]['Error_Message'][] = "Field destination_state is missing.";
                        $errorFlag = 1;
                    }

                    if (array_key_exists("destination_pincode", $value)) {
                        if ($value['destination_pincode'] == '') {
                            $failed[$arr_key]['Error_Message'][] = "Field destination_pincode cannot be left empty.";
                            $errorFlag = 1;
                        }

                        if (strlen($value['destination_pincode']) > 191) {
                            $failed[$arr_key]['Error_Message'][] = "Max allowed length for field destination_pincode exceeded. It should be less than 191 characters.";
                            $errorFlag = 1;
                        }
                    } else {
                        $failed[$arr_key]['Error_Message'][] = "Field destination_pincode is missing.";
                        $errorFlag = 1;
                    }

                    if (array_key_exists("destination_pincode", $value)) {
                        if ($value['destination_pincode'] == '') {
                            $failed[$arr_key]['Error_Message'][] = "Field destination_pincode cannot be left empty.";
                            $errorFlag = 1;
                        }

                        if (strlen(trim($value['destination_pincode'])) > 191) {
                            $failed[$arr_key]['Error_Message'][] = "Max allowed length for field destination_pincode exceeded. It should be less than 191 characters.";
                            $errorFlag = 1;
                        }

                        if (!ctype_digit(trim($value['destination_pincode']))) {
                            $failed[$arr_key]['Error_Message'][] = "Field destination_pincode must contain numbers only.";
                            $errorFlag = 1;
                        }

                        $checkPincode = ServiceablePincode::where('pincode', trim($value['destination_pincode']))->first();
                        if (!isset($checkPincode)) {
                            $failed[$arr_key]['Error_Message'][] = "Given pincode in destination_pincode field is not serviceable.";
                            $errorFlag = 1;
                        }
                    } else {
                        $failed[$arr_key]['Error_Message'][] = "Field destination_pincode is missing.";
                        $errorFlag = 1;
                    }

                    if (array_key_exists("contact_no", $value)) {
                        if ($value['contact_no'] == '') {
                            $failed[$arr_key]['Error_Message'][] = "Field contact_no cannot be left empty.";
                            $errorFlag = 1;
                        } elseif (!preg_match('/^[0-9]{10}+$/', trim($value['contact_no']))) {
                            $failed[$arr_key]['Error_Message'][] = "10 digits number is required for field contact_no. No country code is required.";
                            $errorFlag = 1;
                        }
                    } else {
                        $failed[$arr_key]['Error_Message'][] = "Field contact_no is missing.";
                        $errorFlag = 1;
                    }

                    if (array_key_exists("alternate_contact_no", $value)) {
                        if (trim($value['alternate_contact_no']) != '') {
                            if (!preg_match('/^[0-9]{10}+$/', trim($value['alternate_contact_no']))) {
                                $failed[$arr_key]['Error_Message'][] = "10 digits number is required for field alternate_contact_no. No country code is required.";
                                $errorFlag = 1;
                            }
                        }
                    }

                    if (array_key_exists("payment_mode", $value)) {
                        if ($value['payment_mode'] == '') {
                            $failed[$arr_key]['Error_Message'][] = "Field payment_mode cannot be left empty.";
                            $errorFlag = 1;
                        }

                        if (strlen($value['payment_mode']) > 191) {
                            $failed[$arr_key]['Error_Message'][] = "Max allowed length for field payment_mode exceeded. It should be less than 191 characters.";
                            $errorFlag = 1;
                        }

                        if (trim($value['payment_mode']) != "Prepaid") {
                            if (trim($value['payment_mode']) != "COD") {
                                $failed[$arr_key]['Error_Message'][] = "Field payment_mode must contain Prepaid or COD.";
                                $errorFlag = 1;
                            }
                        }
                    } else {
                        $failed[$arr_key]['Error_Message'][] = "Field payment_mode is missing.";
                        $errorFlag = 1;
                    }

                    if (array_key_exists("collectable_value", $value)) {
                        if ($value['collectable_value'] == '') {
                            $failed[$arr_key]['Error_Message'][] = "Field collectable_value cannot be left empty.";
                            $errorFlag = 1;
                        }

                        if (strlen($value['collectable_value']) > 191) {
                            $failed[$arr_key]['Error_Message'][] = "Max allowed length for field collectable_value exceeded. It should be less than 191 characters.";
                            $errorFlag = 1;
                        }

                        if (!is_numeric(trim($value['collectable_value'])) && !ctype_digit(trim($value['collectable_value'])) || trim($value['collectable_value']) <= '0') {
                            $failed[$arr_key]['Error_Message'][] = "Field collectable_value must contain positive numbers only.";
                            $errorFlag = 1;
                        }
                    } else {
                        $failed[$arr_key]['Error_Message'][] = "Field collectable_value is missing.";
                        $errorFlag = 1;
                    }


                    if (array_key_exists("declared_value", $value)) {
                        if ($value['declared_value'] == '') {
                            $failed[$arr_key]['Error_Message'][] = "Field declared_value cannot be left empty.";
                            $errorFlag = 1;
                        }

                        if (strlen($value['declared_value']) > 191) {
                            $failed[$arr_key]['Error_Message'][] = "Max allowed length for field declared_value exceeded. It should be less than 191 characters.";
                            $errorFlag = 1;
                        }

                        if (!is_numeric(trim($value['declared_value'])) && !ctype_digit(trim($value['declared_value']))) {
                            $failed[$arr_key]['Error_Message'][] = "Field declared_value must contain positive numbers only.";
                            $errorFlag = 1;
                        }
                    } else {
                        $failed[$arr_key]['Error_Message'][] = "Field declared_value is missing.";
                        $errorFlag = 1;
                    }

                    if (array_key_exists("quantity", $value)) {
                        if ($value['quantity'] == '') {
                            $failed[$arr_key]['Error_Message'][] = "Field quantity cannot be left empty.";
                            $errorFlag = 1;
                        }

                        if (strlen($value['quantity']) > 191) {
                            $failed[$arr_key]['Error_Message'][] = "Max allowed length for field quantity exceeded. It should be less than 191 characters.";
                            $errorFlag = 1;
                        }

                        if (!is_numeric(trim($value['quantity'])) && !ctype_digit(trim($value['quantity'])) || trim($value['quantity']) <= '0') {
                            $failed[$arr_key]['Error_Message'][] = "Field quantity must contain positive numbers only.";
                            $errorFlag = 1;
                        }
                    } else {
                        $failed[$arr_key]['Error_Message'][] = "Field quantity is missing.";
                        $errorFlag = 1;
                    }

                    if (array_key_exists("weight", $value)) {
                        if ($value['weight'] == '') {
                            $failed[$arr_key]['Error_Message'][] = "Field weight cannot be left empty.";
                            $errorFlag = 1;
                        }

                        if (strlen($value['weight']) > 191) {
                            $failed[$arr_key]['Error_Message'][] = "Max allowed length for field weight exceeded. It should be less than 191 characters.";
                            $errorFlag = 1;
                        }

                        if (!is_numeric(trim($value['weight'])) && !ctype_digit(trim($value['weight'])) || trim($value['weight']) <= '0') {
                            $failed[$arr_key]['Error_Message'][] = "Field weight must contain positive numbers only.";
                            $errorFlag = 1;
                        }
                    } else {
                        $failed[$arr_key]['Error_Message'][] = "Field weight is missing.";
                        $errorFlag = 1;
                    }

                    //return $failed;
                } else {
                    $arr_key = (isset($value['consignee_name']) && $value['consignee_name'] != '') ? 'consignee_name= ' . trim($value['consignee_name']) : 'No. ' . $i;
                    $failed[$arr_key]['Error_Message'] = "Order ID not set or left empty.";
                    $errorFlag = 1;

                    //return $failed;
                }

                if ($errorFlag != 1) {
                    $awbSeries = $awbSeries + 1;
                    if ($value['payment_mode'] == 'Prepaid')
                        $awb = $data['customer_code'] . 'ASNMP' . $awbSeries;
                    else
                        $awb = $data['customer_code'] . 'ASNMC' . $awbSeries;

                    $value['awb_no'] = $awb;
                    $dataToPush[] = $value;
                    $success[] = ['awb_no' => $value['awb_no'], 'order_id' => $value['order_id']];
                    //$success['order_id'][]=$value['order_id'];
                    //$success[]=$success; 
                }
            }
        } else {
            return $this->response->errorNotFound('No data found');
        }

        File::put($filePath, $awbSeries);
        $responseApi = array();

        if (!empty($success))
            $responseApi['success'] = $success;

        if (!empty($failed))
            $responseApi['failed'] = $failed;

        $dataToPush = json_encode($dataToPush);
        $file = time() . '_file.json';
        $destinationPath = storage_path() . "/app/PUSH/json/";
        if (!is_dir($destinationPath)) {
            mkdir($destinationPath, 0777, true);
        }
        File::put($destinationPath . $file, $dataToPush);

        return $this->response->withItem($responseApi, new ConsignmentClubFactoryTransformer());
    }

    public function getServiceablePincode(Request $request)
    {
        //return $request->pincode;
        $checkPincode = ServiceablePincode::where('pincode', trim($request->pincode))->first();

        if (!$checkPincode) {
            return $this->response->errorNotFound('Pincode Not Serviceable.');
        }
        // Return a single task
        return $this->response->withItem($checkPincode, new PincodeTransformer());
    }

    public function uploadConsignmentsClubFactory(Request $request)
    {
        //var_dump($request->all());die;
        if (isset($request->api_key) && $request->api_key != '') {
            if ($request->api_key != "6R13bYPzfBaVbQbtgvSm")
                return $this->response->errorNotFound('Incorrect API Key.');
        } else
            return $this->response->errorNotFound('API Key Required.');

        if (count($request->shipments) > 50)
            return $this->response->errorUnprocessable('Maximum shipment limit exceeded.');

        //echo "<pre>"; print_r($request->shipments); die;
        $data = $request->all();
        $failed = $success = $dataToPush = array();

        if (isset($data['shipments']) && !empty($data['shipments'])) {
            $i = 0;
            $destinationPath = storage_path() . "/app/ClubFactory/";
            $filePath = $destinationPath . "countAwbClubFactory.txt";
            if (!is_dir($destinationPath)) {
                mkdir($destinationPath, 0777, true);
            }

            if (!File::exists($filePath)) {
                File::put($filePath, '0');
                $awbSeries = File::get($filePath);
            } else {
                $awbSeries = File::get($filePath);
            }

            foreach ($data['shipments'] as $value) {

                echo "<pre>";
                print_r($value);
                //echo $value['goods'][0]['product_description'];die;
                $errorFlag = 0;
                $i = $i + 1;
                if (array_key_exists("awb", $value) && $value['awb'] != '') {

                    $arr_key = trim($value['awb']);
                    echo $arr_key;
                    die("faraz");
                    if (array_key_exists("order_description", $value)) {
                        if ($value['order_description'] == '') {
                            $failed[$arr_key]['Error_Message'][] = "Field order_description cannot be left empty.";
                            $errorFlag = 1;
                        }

                        if (strlen($value['order_description']) > 191) {
                            $failed[$arr_key]['Error_Message'][] = "Max allowed length for field order_description exceeded. It should be less than 191 characters.";
                            $errorFlag = 1;
                        }
                    } else {
                        $failed[$arr_key]['Error_Message'][] = "Field awb cannot be left empty.";
                        $errorFlag = 1;
                    }

                    if (array_key_exists("consignee_name", $value)) {
                        if ($value['consignee_name'] == '') {
                            $failed[$arr_key]['Error_Message'][] = "Field consignee_name cannot be left empty.";
                            $errorFlag = 1;
                        }

                        if (strlen($value['consignee_name']) > 191) {
                            $failed[$arr_key]['Error_Message'][] = "Max allowed length for field consignee_name exceeded. It should be less than 191 characters.";
                            $errorFlag = 1;
                        }
                    } else {
                        $failed[$arr_key]['Error_Message'][] = "Field consignee_name is missing.";
                        $errorFlag = 1;
                    }

                    if (array_key_exists("consignee_address", $value)) {
                        if ($value['consignee_address'] == '') {
                            $failed[$arr_key]['Error_Message'][] = "Field consignee_address cannot be left empty.";
                            $errorFlag = 1;
                        }
                    } else {
                        $failed[$arr_key]['Error_Message'][] = "Field consignee_address is missing.";
                        $errorFlag = 1;
                    }

                    if (array_key_exists("destination_city", $value)) {
                        if ($value['destination_city'] == '') {
                            $failed[$arr_key]['Error_Message'][] = "Field destination_city cannot be left empty.";
                            $errorFlag = 1;
                        }

                        if (strlen($value['destination_city']) > 191) {
                            $failed[$arr_key]['Error_Message'][] = "Max allowed length for field destination_city exceeded. It should be less than 191 characters.";
                            $errorFlag = 1;
                        }
                    } else {
                        $failed[$arr_key]['Error_Message'][] = "Field destination_city is missing.";
                        $errorFlag = 1;
                    }

                    if (array_key_exists("destination_state", $value)) {
                        if ($value['destination_state'] == '') {
                            $failed[$arr_key]['Error_Message'][] = "Field destination_state cannot be left empty.";
                            $errorFlag = 1;
                        }

                        if (strlen($value['destination_state']) > 191) {
                            $failed[$arr_key]['Error_Message'][] = "Max allowed length for field destination_state exceeded. It should be less than 191 characters.";
                            $errorFlag = 1;
                        }
                    } else {
                        $failed[$arr_key]['Error_Message'][] = "Field destination_state is missing.";
                        $errorFlag = 1;
                    }

                    if (array_key_exists("destination_pincode", $value)) {
                        if ($value['destination_pincode'] == '') {
                            $failed[$arr_key]['Error_Message'][] = "Field destination_pincode cannot be left empty.";
                            $errorFlag = 1;
                        }

                        if (strlen($value['destination_pincode']) > 191) {
                            $failed[$arr_key]['Error_Message'][] = "Max allowed length for field destination_pincode exceeded. It should be less than 191 characters.";
                            $errorFlag = 1;
                        }
                    } else {
                        $failed[$arr_key]['Error_Message'][] = "Field destination_pincode is missing.";
                        $errorFlag = 1;
                    }

                    if (array_key_exists("destination_pincode", $value)) {
                        if ($value['destination_pincode'] == '') {
                            $failed[$arr_key]['Error_Message'][] = "Field destination_pincode cannot be left empty.";
                            $errorFlag = 1;
                        }

                        if (strlen(trim($value['destination_pincode'])) > 191) {
                            $failed[$arr_key]['Error_Message'][] = "Max allowed length for field destination_pincode exceeded. It should be less than 191 characters.";
                            $errorFlag = 1;
                        }

                        if (!ctype_digit(trim($value['destination_pincode']))) {
                            $failed[$arr_key]['Error_Message'][] = "Field destination_pincode must contain numbers only.";
                            $errorFlag = 1;
                        }

                        $checkPincode = ServiceablePincode::where('pincode', trim($value['destination_pincode']))->first();
                        if (!isset($checkPincode)) {
                            $failed[$arr_key]['Error_Message'][] = "Given pincode in destination_pincode field is not serviceable.";
                            $errorFlag = 1;
                        }
                    } else {
                        $failed[$arr_key]['Error_Message'][] = "Field destination_pincode is missing.";
                        $errorFlag = 1;
                    }

                    if (array_key_exists("contact_no", $value)) {
                        if ($value['contact_no'] == '') {
                            $failed[$arr_key]['Error_Message'][] = "Field contact_no cannot be left empty.";
                            $errorFlag = 1;
                        } elseif (!preg_match('/^[0-9]{10}+$/', trim($value['contact_no']))) {
                            $failed[$arr_key]['Error_Message'][] = "10 digits number is required for field contact_no. No country code is required.";
                            $errorFlag = 1;
                        }
                    } else {
                        $failed[$arr_key]['Error_Message'][] = "Field contact_no is missing.";
                        $errorFlag = 1;
                    }

                    if (array_key_exists("alternate_contact_no", $value)) {
                        if (trim($value['alternate_contact_no']) != '') {
                            if (!preg_match('/^[0-9]{10}+$/', trim($value['alternate_contact_no']))) {
                                $failed[$arr_key]['Error_Message'][] = "10 digits number is required for field alternate_contact_no. No country code is required.";
                                $errorFlag = 1;
                            }
                        }
                    }

                    if (array_key_exists("payment_mode", $value)) {
                        if ($value['payment_mode'] == '') {
                            $failed[$arr_key]['Error_Message'][] = "Field payment_mode cannot be left empty.";
                            $errorFlag = 1;
                        }

                        if (strlen($value['payment_mode']) > 191) {
                            $failed[$arr_key]['Error_Message'][] = "Max allowed length for field payment_mode exceeded. It should be less than 191 characters.";
                            $errorFlag = 1;
                        }

                        if (trim($value['payment_mode']) != "Prepaid") {
                            if (trim($value['payment_mode']) != "COD") {
                                $failed[$arr_key]['Error_Message'][] = "Field payment_mode must contain Prepaid or COD.";
                                $errorFlag = 1;
                            }
                        }
                    } else {
                        $failed[$arr_key]['Error_Message'][] = "Field payment_mode is missing.";
                        $errorFlag = 1;
                    }

                    if (array_key_exists("collectable_value", $value)) {
                        if ($value['collectable_value'] == '') {
                            $failed[$arr_key]['Error_Message'][] = "Field collectable_value cannot be left empty.";
                            $errorFlag = 1;
                        }

                        if (strlen($value['collectable_value']) > 191) {
                            $failed[$arr_key]['Error_Message'][] = "Max allowed length for field collectable_value exceeded. It should be less than 191 characters.";
                            $errorFlag = 1;
                        }

                        if (!is_numeric(trim($value['collectable_value'])) && !ctype_digit(trim($value['collectable_value'])) || trim($value['collectable_value']) <= '0') {
                            $failed[$arr_key]['Error_Message'][] = "Field collectable_value must contain positive numbers only.";
                            $errorFlag = 1;
                        }
                    } else {
                        $failed[$arr_key]['Error_Message'][] = "Field collectable_value is missing.";
                        $errorFlag = 1;
                    }


                    if (array_key_exists("declared_value", $value)) {
                        if ($value['declared_value'] == '') {
                            $failed[$arr_key]['Error_Message'][] = "Field declared_value cannot be left empty.";
                            $errorFlag = 1;
                        }

                        if (strlen($value['declared_value']) > 191) {
                            $failed[$arr_key]['Error_Message'][] = "Max allowed length for field declared_value exceeded. It should be less than 191 characters.";
                            $errorFlag = 1;
                        }

                        if (!is_numeric(trim($value['declared_value'])) && !ctype_digit(trim($value['declared_value']))) {
                            $failed[$arr_key]['Error_Message'][] = "Field declared_value must contain positive numbers only.";
                            $errorFlag = 1;
                        }
                    } else {
                        $failed[$arr_key]['Error_Message'][] = "Field declared_value is missing.";
                        $errorFlag = 1;
                    }

                    if (array_key_exists("quantity", $value)) {
                        if ($value['quantity'] == '') {
                            $failed[$arr_key]['Error_Message'][] = "Field quantity cannot be left empty.";
                            $errorFlag = 1;
                        }

                        if (strlen($value['quantity']) > 191) {
                            $failed[$arr_key]['Error_Message'][] = "Max allowed length for field quantity exceeded. It should be less than 191 characters.";
                            $errorFlag = 1;
                        }

                        if (!is_numeric(trim($value['quantity'])) && !ctype_digit(trim($value['quantity'])) || trim($value['quantity']) <= '0') {
                            $failed[$arr_key]['Error_Message'][] = "Field quantity must contain positive numbers only.";
                            $errorFlag = 1;
                        }
                    } else {
                        $failed[$arr_key]['Error_Message'][] = "Field quantity is missing.";
                        $errorFlag = 1;
                    }

                    if (array_key_exists("weight", $value)) {
                        if ($value['weight'] == '') {
                            $failed[$arr_key]['Error_Message'][] = "Field weight cannot be left empty.";
                            $errorFlag = 1;
                        }

                        if (strlen($value['weight']) > 191) {
                            $failed[$arr_key]['Error_Message'][] = "Max allowed length for field weight exceeded. It should be less than 191 characters.";
                            $errorFlag = 1;
                        }

                        if (!is_numeric(trim($value['weight'])) && !ctype_digit(trim($value['weight'])) || trim($value['weight']) <= '0') {
                            $failed[$arr_key]['Error_Message'][] = "Field weight must contain positive numbers only.";
                            $errorFlag = 1;
                        }
                    } else {
                        $failed[$arr_key]['Error_Message'][] = "Field weight is missing.";
                        $errorFlag = 1;
                    }

                    //return $failed;
                } // if(array_key_exists("awb",$value) && $value['awb'] != '') ends here.
                else {
                    $arr_key = (isset($value['consignee_info']['consignee_name']) && $value['consignee_info']['consignee_name'] != '') ? 'consignee_name= ' . trim($value['consignee_info']['consignee_name']) : 'No. ' . $i;
                    //echo $arr_key; die;
                    $failed[$arr_key]['Error_Message'] = "AWB not set or left empty.";
                    $errorFlag = 1;

                    //return $failed;
                }
                //return $failed;
                if ($errorFlag != 1) {
                    $awbSeries = $awbSeries + 1;
                    if ($value['payment_mode'] == 'Prepaid')
                        $awb = $data['customer_code'] . 'SXMP' . $awbSeries;
                    else
                        $awb = $data['customer_code'] . 'SXMC' . $awbSeries;

                    $value['awb_no'] = $awb;
                    $dataToPush[] = $value;
                    $success[] = ['awb_no' => $value['awb_no'], 'order_id' => $value['order_id']];
                    //$success['order_id'][]=$value['order_id'];
                    //$success[]=$success; 
                }
            } // foreach ($data['shipments'] as $value) ends here.
        } // if(isset($data['shipments']) && !empty($data['shipments'])) ends here.
        else {
            return $this->response->errorNotFound('No data found');
        }

        File::put($filePath, $awbSeries);
        $responseApi = array();

        if (!empty($success))
            $responseApi['success'] = $success;

        if (!empty($failed))
            $responseApi['failed'] = $failed;

        $dataToPush = json_encode($dataToPush);
        $file = time() . '_file.json';
        $destinationPath = storage_path() . "/app/ClubFactory/json/";
        if (!is_dir($destinationPath)) {
            mkdir($destinationPath, 0777, true);
        }
        File::put($destinationPath . $file, $dataToPush);

        return $this->response->withItem($responseApi, new ConsignmentClubFactoryTransformer());
    } // public function uploadConsignmentsClubFactory(Request $request) ends here.

    public function setConsVolWeight(Request $request)
    {
        $data = $request->all();

        if (!isset($data['api_key']))
            return response()->json(['successful' => 'false', 'message' => 'API Key Required', 'errors' => ['API Key Required']]);

        if (trim($data['api_key']) != 'D53KTaAky8IQzdwDVhOy')
            return response()->json(['successful' => 'false', 'message' => 'Invalid API Key', 'errors' => ['Invalid API Key']]);

        if (!isset($data['awb']) || trim($data['awb']) == '')
            return response()->json(['successful' => 'false', 'message' => 'Field awb is required', 'errors' => ['Field awb is required']]);

        if (!isset($data['length']) || trim($data['length']) == '')
            return response()->json(['successful' => 'false', 'message' => 'Field length is required', 'errors' => ['Field length is required']]);

        if (!isset($data['height']) || trim($data['height']) == '')
            return response()->json(['successful' => 'false', 'message' => 'Field height is required', 'errors' => ['Field height is required']]);

        if (!isset($data['Width']) || trim($data['Width']) == '')
            return response()->json(['successful' => 'false', 'message' => 'Field Width is required', 'errors' => ['Field Width is required']]);

        if (!isset($data['weight']) || trim($data['weight']) == '')
            return response()->json(['successful' => 'false', 'message' => 'Field weight is required', 'errors' => ['Field weight is required']]);

        if (!isset($data['deviceId']) || trim($data['deviceId']) == '')
            return response()->json(['successful' => 'false', 'message' => 'Field deviceId is required', 'errors' => ['Field deviceId is required']]);

        if (!isset($data['Date']) || trim($data['Date']) == '')
            return response()->json(['successful' => 'false', 'message' => 'Field Date is required', 'errors' => ['Field Date is required']]);

        if (!isset($data['Time']) || trim($data['Time']) == '')
            return response()->json(['successful' => 'false', 'message' => 'Field Time is required', 'errors' => ['Field Time is required']]);
        //return "faraz";
        $consignment = Consignment::select('id', 'awb')->where('awb', trim($data['awb']))->orderBy('updated_at', 'desc')->first();
        if (!$consignment) {
            return response()->json(['successful' => 'false', 'message' => 'Consignment Not Found', 'errors' => ['Consignment Not Found']]);
        }

        //$consignment = Consignment::findorFail($id);
        $lwh = trim($data['length']) . 'X' . trim($data['Width']) . 'X' . trim($data['height']);
        $consignment->updateUntouched(
            [
                'lwh' => $lwh,
                'vol_weight' => trim($data['weight']),
            ]
        );

        return response()->json(['successful' => 'true', 'message' => null, 'errors' => []]);
    }

    public function updateNdrClient(Request $request)
    {
        if (!isset($request->api_key) || $request->api_key == '') {
            return $this->response->errorNotFound('API Key Required');
        }

        $valid_keys = array('RFyon1NTJiqsIoNRL8Zr');

        if (!in_array(trim($request->api_key), $valid_keys)) {
            return $this->response->errorNotFound('Invalid API Key');
        }

        if (!isset($request->customer_code) || $request->customer_code == '') {
            return $this->response->withError('Customer Code Field is compulsory.', 422);
        }

        $consignment = Consignment::select('id', 'awb', 'current_status', 'remarks', 'last_updated_by', 'branch', 'drs_code', 'bag_code')->where('awb', trim($request->awb))->where('customer_name', trim($request->customer_code))->first();

        if (!$consignment) {
            return $this->response->errorNotFound('Shipment Not Found.');
        }

        if ($consignment->current_status == \Config::get('constants.outScanbranch') && $consignment->remarks == 'OFD Reinitiated By Client Due To Fake Remarks') {
            return $this->response->withError('NDR already updated by client for this shipment.', 422);
        }

        if ($consignment->current_status != \Config::get('constants.deliveryStatus3')) {
            return $this->response->withError('Shipment cannot be updated at this stage.', 422);
        }

        if ($consignment->current_status == \Config::get('constants.deliveryStatus3') && $consignment->remarks == 'Order Cancelled By Client') {
            return $this->response->withError('Shipment has already been cancelled by client.', 422);
        }
        $fake_remarks_by = trim($consignment->last_updated_by);
        $branch = trim($consignment->branch);
        $drs_code = trim($consignment->drs_code);
        $bag_code = trim($consignment->bag_code);

        ConsignmentUpdate::create([
            'consignment_id' => $consignment->id,
            'last_updated_on' => \Carbon\Carbon::now()->toDateString(),
            'location' => "Client Location",
            'last_updated_by' => trim($request->input('customer_code')) . " - NDR API",
            'current_status' => \Config::get('constants.outScanbranch'),
            'drs_code' => $drs_code,
            'bag_code' => $bag_code,
            'remarks' => 'OFD Reinitiated By Client Due To Fake Remarks'
        ]);

        $consignment = Consignment::findorFail($consignment->id);
        $consignment->update([
            'last_updated_on' => \Carbon\Carbon::now()->toDateString(),
            'last_updated_by' => trim($request->input('customer_code')) . " - NDR API",
            'current_status' => \Config::get('constants.outScanbranch'),
            'prev_status' => $consignment->current_status,
            'remarks' => 'OFD Reinitiated By Client Due To Fake Remarks'
        ]);

        NdrClientUpdate::create([
            'consignment_id' => $consignment->id,
            'client_name' => trim($request->input('customer_code')),
            'fake_remarks_by' => $fake_remarks_by,
            'branch' => $branch,
            'drs_code' => $drs_code
        ]);

        return $this->response->withItem($consignment, new NdrClientUpdateTransformer());
    }

    public function addMultipleConsignmentPackets(Request $request)
    {
        // echo "<pre>"; print_r($_REQUEST); die;
        $validator = \Validator::make(
            $request->all(),

            [
                'shippers_reference_number' => 'bail|required|unique:consignments,order_id',
            ],
            [
                'shippers_reference_number.required' => 'Order id is required.',
                'shippers_reference_number.unique' => 'Order id has already been taken.'
            ]

        );

        if ($validator->fails()) {
            return response()->json($validator->messages(), 200);
        }

        if (!isset($request->no_of_box) || $request->no_of_box == '' || $request->no_of_box == '0') {
            return $this->response->errorNotFound('No of box is Required Field and shouold be grater than 0');
        }

        if (trim($request->input('api_key')) == 'c41c30a32ee11f6e514e' || trim($request->input('api_key')) == 'Ke39sqMoK9Fhk2jwi5Id') {
            if (!isset($request->vol_weight) || $request->vol_weight == '')
                return $this->response->errorNotFound('Volumetric Weight is required.');
            else
                $vol_wt = trim($request->vol_weight);
        }
        if (!isset($request->customer_code) || $request->customer_code == '') {
            return $this->response->errorNotFound('Customer Code is required.');
        }

        $pymt_mode = strtolower(trim($request->input('payment_mode')));

        if ($pymt_mode !== 'cod') {
            if ($pymt_mode !== 'prepaid') {
                $err = "Payment mode is require field and it should Prepaid or COD only";
                return $this->response->errorInternalError($err);
            }
        }

        if (strtolower(trim($request->customer_code)) == 'nmbs' || strtolower(trim($request->customer_code)) == '1mghs' || strtolower(trim($request->customer_code)) == 'shcs' || strtolower(trim($request->customer_code)) == 'pckr' || strtolower(trim($request->customer_code)) == 'nyka' || strtolower(trim($request->customer_code)) == 'itl' || strtolower(trim($request->customer_code)) == 'miko' || strtolower(trim($request->customer_code)) == 'intgs' || strtolower(trim($request->customer_code)) == 'grwsle' || strtolower(trim($request->customer_code)) == 'tgf' || strtolower(trim($request->customer_code)) == 'nykaa-d' || strtolower(trim($request->customer_code)) == 'nykaafashion') {
            if (!isset($request->pickup_location_name) || $request->pickup_location_name == '') {
                return $this->response->errorNotFound('Pickup Location Name is required.');
            }

            if (!isset($request->pickup_location_address) || $request->pickup_location_address == '') {
                return $this->response->errorNotFound('Pickup Location Address is required.');
            }

            if (!isset($request->pickup_location_contact_number) || $request->pickup_location_contact_number == '') {
                return $this->response->errorNotFound('Pickup Location Contact Number is required.');
            }

            if (!isset($request->pickup_location_city) || $request->pickup_location_city == '') {
                return $this->response->errorNotFound('Pickup Location City is required.');
            }

            if (!isset($request->pickup_location_pincode) || $request->pickup_location_pincode == '') {
                return $this->response->errorNotFound('Pickup Location Pincode is required.');
            }
        }

        if (trim($request->input('payment_mode')) == 'COD' && trim($request->input('cod_amount')) <= 0 || trim($request->input('payment_mode')) == 'COD' && trim($request->input('cod_amount')) == null || trim($request->input('payment_mode')) == 'COD' && trim($request->input('cod_amount')) == '') {
            $err = "COD amount field cannot be blank or 0";
            return $this->response->errorInternalError($err);
        } elseif (trim($request->input('box_weightkgs')) <= 0 || trim($request->input('box_weightkgs')) == '' || trim($request->input('box_weightkgs')) == null) {
            $err = "box_weightkgs field cannot be blank or 0";
            return $this->response->errorInternalError($err);
        }
        if (trim($request->input('consignee_name')) == null || trim($request->input('consignee_name')) == '') {
            $err = "Consignee field cannot be blank.";
            return $this->response->errorInternalError($err);
        }
        if ($request->input('consignee_address_line_1') == null || $request->input('consignee_address_line_1') == '') {
            $err = "Consignee Address cannot be blank.";
            return $this->response->errorInternalError($err);
        }

        if ($request->input('consignee_pincode') == '' || $request->input('consignee_pincode') == null) {
            return $this->response->errorNotFound('Pincode is required field.');
        }

        if ($request->input('consignee_phone_number') == '' || $request->input('consignee_phone_number') == null) {
            return $this->response->errorNotFound('Consignee Phone Number is required field.');
        }
        if ($request->input('consignee_mobile') == '' || $request->input('consignee_mobile') == null) {
            return $this->response->errorNotFound('Consignee Mobile is required field.');
        }
        if ($request->input('consignee_city') == '' || $request->input('consignee_city') == null) {
            return $this->response->errorNotFound('Consignee Mobile is required field.');
        }

        $pincode = trim($request->input('consignee_pincode'));

        if (isset($pincode) && !empty($pincode)) {
            $check_branch = BranchPincode::where('pincode', $pincode)->first();
        }
        if (isset($check_branch)) {
            $check_branch = trim($check_branch->branch);
            if ($check_branch == '' || $check_branch == 'ODA') {
                $check_branch = 'TBA';
            }
        } else {
            $check_branch = 'TBA';
        }



        $success = array();
        $failure = array();


        for ($i = 1; $i <= $request->no_of_box; $i++) {

            if (isset($_REQUEST['api_key']) && $_REQUEST['api_key'] != '') {
                if (trim($request->input('api_key')) == 'qT1FwV1wUeDtUz6uzCkl' || trim($request->input('api_key')) == 'c41c30a32ee11f6e514e' || trim($request->input('api_key')) == '1mmENvHGJ1l5lxSRaqZp' || trim($request->input('api_key')) == '9PnpAtXeMdhyQTNKUzVp' || trim($request->input('api_key')) == 'Ke39sqMoK9Fhk2jwi5Id' || trim($request->input('api_key')) == 'RFyon1NTJiqsIoNRL8Zr' || trim($request->input('api_key')) == 'wxZpfKhKwDwuIykMHC7V' || trim($request->input('api_key')) == 'tneWnnRMAKLNC9DPZA0j' || trim($request->input('api_key')) == '6R13bYPzfBaVbQbtgvSm' || trim($request->input('api_key')) == 'sO2FKotKz1v17LfIZz7v' || trim($request->input('api_key')) == 'RqD5ZeJmJQGikXJSbukx' || trim($request->input('api_key')) == 'qJxVfw5ZRT3PGhpwmGIQ' || trim($request->input('api_key')) == 'DxPsJWnZidMPHmsfZuyV' || trim($request->input('api_key')) == '9Msnc8WF6v7xpVvfIuPI' || trim($request->input('api_key')) == 'Gu49dh4Gwri87xEk7Hw0' || trim($request->input('api_key')) == 'spYonAOpRiQNXSforOut') {
                    $consignment = new Consignment;
                } else {
                    return $this->response->errorNotFound('Invalid API Key');
                }
            } else {
                return $this->response->errorNotFound('API Key Required');
            }

            $consignment->pickup_location_name = trim($request->input('pickup_location_name'));
            $consignment->pickup_location_contact_number = trim($request->input('pickup_location_contact_number'));
            $consignment->pickup_location_address = trim($request->input('pickup_location_address'));
            $consignment->pickup_location_city = trim($request->input('pickup_location_city'));
            $consignment->pickup_location_pincode = trim($request->input('pickup_location_pincode'));


            $consignment->consignee = trim($request->input('consignee_name'));
            $consignment->consignee_address = $request->input('consignee_address_line_1') . '' . $request->input('consignee_address_line_2') . ' ' . $request->input('consignee_address_line_3') . ' ' . $request->input('consignee_address_line_4');


            $currAwb = DB::table('awb_series')->where('customer_name', trim($request->customer_code))->first();
            if (!empty($currAwb)) {
                if ($i == 1) {
                    $temp0 = sprintf("%06d", $currAwb->awb + 1);
                }
                $temp = sprintf("%06d", $currAwb->awb + 1);
                if (strtolower(trim($request->input('payment_mode'))) == 'cod') {
                    $consignment->awb = 'NYKAADMC' . $temp0 . "-$i";
                } elseif (strtolower(trim($request->input('payment_mode'))) == 'prepaid') {
                    $consignment->awb = 'NYKAADMP' . $temp0 . "-$i";
                }
            }



            $consignment->data_received_date = \Carbon\Carbon::now()->toDateString();
            $consignment->order_id = trim($request->input('shippers_reference_number'));
            $consignment->customer_name = strtoupper(trim($request->input('customer_code')));
            $consignment->collectable_value = (strtolower(trim($request->input('payment_mode'))) == "prepaid") ? '0' : trim($request->input('cod_amount'));
            $consignment->payment_mode = (strtolower(trim($request->input('payment_mode'))) == "prepaid") ? 'Prepaid' : 'COD';
            $consignment->item_description = trim($request->input('content_description'));


            $consignment->destination_city = trim($request->input('consignee_city'));
            $consignment->pincode = trim($request->input('consignee_pincode'));
            $consignment->state = '';
            $consignment->mobile = trim($request->input('consignee_phone_number')) . ' / ' . trim($request->input('consignee_mobile'));
            $consignment->current_status = 'Soft Data Upload';
            $consignment->prev_status = '';
            $consignment->prev_sub_status = '';
            $consignment->last_updated_on = \Carbon\Carbon::now()->toDateString();
            $consignment->last_updated_by = trim($request->input('customer_code')) . ' - API';
            $consignment->pcs = trim($request->input('piece'));
            $consignment->weight = trim($request->input('box_weightkgs'));
            $consignment->price = trim($request->input('declared_value'));
            $consignment->branch = $check_branch;
            $consignment->client_vol_weight = isset($vol_wt) ? $vol_wt : null;

            if (strtolower($request->payment_mode) == 'cod') {
                if ($i == 1) {
                    $consignment->collectable_value = trim($request->input('cod_amount'));
                } else {
                    $consignment->collectable_value = '0.1';
                }
            }

            if ($consignment->save()) {
                $insertedId = $consignment->id;

                ConsignmentUpdate::create([
                    'consignment_id' => $insertedId,
                    'last_updated_on' => \Carbon\Carbon::now()->toDateString(),
                    'location' => $request->input('customer_code') . ' - Location',
                    'last_updated_by' => $request->input('customer_code') . ' - API',
                    'current_status' => 'Soft Data Upload',
                    'remarks' => '',
                    'bag_code' => '',
                    'drs_code' => ''

                ]);

                $success[] = $consignment;

                DB::table('awb_series')
                    ->where('customer_name', $request->customer_code)
                    ->update(array('awb' => $temp0));
            } else {
                $failure[] = array('order_id' => $consignment->order_id, 'message' => 'Something is wrong with creating order.');
            }
        }

        if (isset($success)) {
            foreach ($success as $key => $temp) {
                if ($key == 0) {
                    $temp["is_primary"] = "true";
                } else {
                    $temp["is_primary"] = "false";
                }
                unset($temp["id"]);
            }
        }

        if (isset($failure)) {
            $failure = array_map("unserialize", array_unique(array_map("serialize", $failure)));
        }

        return response()->json(['success' => $success, 'failure' => $failure]);
    }

    public function trackMultipleConsignmentPackets(Request $request)
    {

        if ($request->awb == '') {
            return response(array('error' => 'true', 'success' => 'false', 'messege' => 'awb is require field', 'data' => []));
        }
        if ($request->api_key == '') {
            return response(array('error' => 'true', 'success' => 'false', 'messege' => 'api key is require field', 'data' => []));
        }
        if (trim($request->api_key) != 'Gu49dh4Gwri87xEk7Hw0') {
            return response(array('error' => 'true', 'success' => 'false', 'messege' => 'invalid api key', 'data' => []));
        }

        $awb = $request->awb;

        $awb = substr($awb, 0, -2);

        $consignments = DB::table('consignments')->select('id', 'awb', 'order_id', 'data_received_date', 'pickup_location_name', 'pickup_location_contact_number', 'pickup_location_address', 'pickup_location_city', 'pickup_location_pincode', 'pcs', 'customer_name', 'collectable_value', 'price', 'payment_mode', 'item_description', 'consignee', 'consignee_address', 'destination_city', 'pincode', 'current_status', 'remarks', 'no_of_attempts', 'last_updated_on', 'last_updated_by', 'branch', 'delivered_date_time', 'pickup_date', 'inscan_date', 'rto_date', 'created_at', 'updated_at')->where('awb', 'like', $awb . '%')->get()->toArray();

        $myConsignments = array();
        if (!empty($consignments)) {
            foreach ($consignments as $key => $cons) {
                ($cons->remarks == null) ? $cons->remarks = '' : $cons->remarks;
                ($cons->delivered_date_time == null) ? $cons->delivered_date_time = '' : $cons->delivered_date_time;
                ($cons->pickup_date == null) ? $cons->pickup_date = '' : $cons->pickup_date;
                ($cons->inscan_date == null) ? $cons->inscan_date = '' : $cons->inscan_date;
                ($cons->rto_date == null) ? $cons->rto_date = '' : $cons->rto_date;

                $updates = DB::table('consignment_updates')->select('last_updated_on', 'location', 'last_updated_by', 'current_status', 'remarks', 'created_at', 'updated_at')->where('consignment_id', $cons->id)->get();
                $myConsignments[] = array('shipment' => $cons, 'history' => $updates);
                unset($cons->id);
            }
            return response(array('error' => 'false', 'success' => 'true', 'messege' => 'data fetched successfully', 'data' => $myConsignments));
        } else {
            return response(array('error' => 'true', 'success' => 'false', 'messege' => 'no order associated with this awb', 'data' => []));
        }
    }

    public function doPickup(Request $request)
    {
        //return $request->all();

        if (!isset($request->api_key) || $request->api_key == '') {
            return $this->response->errorNotFound('API Key Required');
        }

        $valid_keys = array('RFyon1NTJiqsIoNRL8Zr');

        if (!in_array(trim($request->api_key), $valid_keys)) {
            return $this->response->errorNotFound('Invalid API Key');
        }

        if (!isset($request->awb) || $request->awb == '') {
            return $this->response->withError('AWB Field is compulsory.', 422);
        }

        if (!isset($request->c_code) || $request->c_code == '') {
            return $this->response->withError('Customer Code Field is compulsory.', 422);
        }

        $shipment = ReadyToPickup::select('id', 'awb')->where('awb', trim($request->awb))->first();

        if ($shipment) {
            return $this->response->errorNotFound('Already Marked For Pickup');
        }

        $consignment = Consignment::select('id', 'awb')->where('awb', trim($request->awb))->where('customer_name', trim($request->c_code))->first();

        if (!$consignment) {
            return $this->response->errorNotFound('Shipment Not Found.');
        }

        ReadyToPickup::create([
            'awb' => trim($request->awb),
            'client' => trim($request->c_code),
            'notified' => 0
        ]);

        return $this->response->withItem($consignment, new DoPickupTransformer());
    }

    public function getDeliveryTat(Request $request)
    {
        //return $request->all();

        if (!isset($request->api_key) || $request->api_key == '') {
            return $this->response->errorNotFound('API Key Required');
        }

        $valid_keys = array('RFyon1NTJiqsIoNRL8Zr');
        $pickup_cities = array('mum', 'del', 'bang', 'kol');

        if (!in_array(trim($request->api_key), $valid_keys)) {
            return $this->response->errorNotFound('Invalid API Key');
        }

        if (!isset($request->pincode) || $request->pincode == '') {
            return $this->response->withError('AWB Field is compulsory.', 422);
        }

        if (!isset($request->pick_city_code) || $request->pick_city_code == '') {
            return $this->response->withError('Customer Code Field is compulsory.', 422);
        }

        if (!in_array(strtolower(trim($request->pick_city_code)), $pickup_cities)) {
            return $this->response->errorNotFound('Invalid pick_city_code. Must contain any one of these (mum, del, bang, kol');
        }

        $column_name = strtolower(trim($request->pick_city_code)) . "_tat";
        //return $column_name;

        $tat = BranchPincodeTat::select($column_name)->where('pincode', trim($request->pincode))->first();

        $hours = $tat->$column_name;
        $date_today = \Carbon\Carbon::today()->toDateString();
        $MyDateCarbon = \Carbon\Carbon::parse($date_today);
        $final_date = $MyDateCarbon->addHours($hours)->toDateString();
        $data = ['hours' => $hours, 'date' => $final_date];

        if (!$tat) {
            return $this->response->errorNotFound('Data Not Found.');
        }
        return $this->response->withItem($data, new PincodeTatTransformer());
    }
}
