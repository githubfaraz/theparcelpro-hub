<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Order;
use App\DeliveryPartner;
use App\OrderUpdate;
use App\User;
use App\Warehouse;
use App\StatusMapping;
use App\UserAddress;
use Illuminate\Support\Facades\Input;
use Excel;
use Illuminate\Support\Facades\Log;
use Auth;
use DB;
use Gate;
use Barryvdh\DomPDF\Facade as PDF;
use Monolog\Logger;
use Monolog\Handler\StreamHandler;
use App\CodRemittance;

class OrderController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        $customer_name = $request->input('customer_name') ? implode(',', $request->input('customer_name')) : "";
        $current_status = $request->input('current_status') ? implode(',', $request->input('current_status')) : "";
        $customers = User::select('name', 'username')->where('user_type', '5')->where('is_active', '1')->orderBy('name')->get();
        $del_partners = Order::select('delivery_partner')->distinct()->get();
        $del_partner = $request->input('del_partner') ? implode(',', $request->input('del_partner')) : "";

        if (Input::get('date_from')) {
            $date_from = Input::get('date_from');
        } else {
            $date_from = \Carbon\Carbon::today()->toDateString();
        }

        if (Input::get('date_to')) {
            $date_to = Input::get('date_to');
        } else {
            $date_to = \Carbon\Carbon::today()->toDateString();
        }
        $MyDateCarbon = \Carbon\Carbon::parse($date_to);
        $date_to = $MyDateCarbon->addDays(1)->toDateString();

        //echo ''. $date_from .', '. $date_to;die;

        $results = Order::whereDate('created_at', '>=', $date_from)->whereDate('created_at', '<', $date_to);

        if ($request->has('del_partner'))
            $results = $results->whereIn('delivery_partner', explode(',', $del_partner))->orderBy('created_at', 'desc');

        if ($request->has('customer_name')) {
            if (in_array('1', $request->input('customer_name'))){
                // die("khan");
                $results = $results->where('is_walk_in', 1)->orderBy('created_at', 'desc');
            } else {
                $results = $results->whereIn('customer_name', explode(',', $customer_name))->orderBy('created_at', 'desc');
            }
        }

        if ($request->has('current_status'))
            $results = $results->whereIn('current_status', explode(',', $current_status))->orderBy('created_at', 'desc');

        if ($request->has('isWalkIn'))
            $results = $results->where('is_walk_in', 1)->orderBy('created_at', 'desc');
        // DB::enableQueryLog();
        $consignments = $results->paginate(10);
        // dd(DB::getQueryLog());
        return view('orders.index', compact('consignments', 'customers', 'del_partners'));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        $customers = User::select('name', 'username')->where('user_type', '5')->where('is_active', '1')->orderBy('name')->get();
        return view('orders.create', compact('customers'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        if (trim($request->awb) == '') {
            if ($request->payment_mode == 'COD') {
                $awb = 'JNGC' . substr(hexdec(uniqid()), 0, 8);
            } else if ($request->payment_mode == 'Reverse') {
                $awb = 'JNGR' . substr(hexdec(uniqid()), 0, 8);
            } else {
                $awb = 'JNGP' . substr(hexdec(uniqid()), 0, 8);
            }
        } else {
            $awb = strtoupper(trim($request->awb));
        }
        $data = [
            "awb" => $awb,
            "order_id" => strtoupper(trim($request->order_id)),
            "customer_name" => trim($request->sender_name),
            "item_description" => trim($request->item_description),
            "sender_name" => ucwords(strtolower(trim($request->sender_name))),
            "sender_address" => ucwords(strtolower(trim($request->sender_address))),
            "sender_city" => ucwords(strtolower(trim($request->sender_city))),
            "sender_pincode" => trim($request->sender_pincode),
            "sender_state" => ucwords(strtolower(trim($request->sender_state))),
            "sender_mobile" => trim($request->sender_mobile),
            "consignee" => ucwords(strtolower(trim($request->consignee))),
            "consignee_address" => ucwords(strtolower(trim($request->consignee_address))),
            "destination_city" => ucwords(strtolower(trim($request->destination_city))),
            "pincode" => trim($request->pincode),
            "state" => ucwords(strtolower(trim($request->state))),
            "mobile" => trim($request->mobile),
            "payment_mode" => $request->payment_mode,
            "collectable_value" => ($request->payment_mode == 'COD') ? trim($request->collectable_value) : '0',
            "is_walk_in" => ($request->sender_type == 'Walk In') ? 1 : 0,
            "price" => trim($request->price),
            "pcs" => trim($request->pcs),
            "weight" => trim($request->weight),
            "length" => trim($request->length),
            "width" => trim($request->width),
            "height" => trim($request->height),
            "current_status" => 'Soft Data Upload',
            "mapped_status" => 'Soft Data Upload',
            "mapped_codes" => 'PENP',
            "last_updated_by" => Auth::user()->username,
            "last_updated_on" => \Carbon\Carbon::now()->toDateString(),
        ];

        Order::create($data);
        $date_from = \Carbon\Carbon::today()->toDateString();
        $date_to = \Carbon\Carbon::today()->toDateString();
        $MyDateCarbon = \Carbon\Carbon::parse($date_to);
        $date_to = $MyDateCarbon->addDays(1)->toDateString();
        if ($request->sender_type === 'Walk In')
            return redirect('orders?date_from=' . $date_from . '&date_to=' . $date_to . '&customer_name%5B%5D=1');
        else
            return redirect('orders');
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        //\DB::enableQueryLog();
        $consignment = Order::with(
            array(
                'order_updates' => function ($query) {
                    $query->select('order_id', 'current_status', 'created_at', 'location', 'last_updated_by', 'remarks');
                }
            )
        )->with('warehouse')->with(
                array(
                    'users' => function ($query) {
                        $query->select('name', 'username', 'id')->with('user_address');
                    }
                )
            )->where('id', $id)->first();

        //dd(\DB::getQueryLog());

        // echo "<pre>";
        // print_r($consignment->toArray());
        // die;

        return view('orders.show', compact('consignment'));
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        $consignment = Order::findorFail($id);

        //return "done";
        return view('orders.edit', compact('consignment'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        // echo '<pre>';
        // print_r($request->all());
        // die;
        $consignment = Order::findorFail($id);
        $consignment->updateUntouched($request->all());
        return redirect('orders');
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        $order = Order::findorFail($id);
        $order->order_updates()->forceDelete();
        $order->forceDelete();
        return redirect('orders');
    }

    public function exportExcel(Request $request)
    {
        //echo "faraz";
        //die;
        ini_set('max_execution_time', 0);
        ini_set('memory_limit', '-1');
        $executionStartTime = microtime(true);

        if (Input::get('date_from')) {
            $date_from = Input::get('date_from');
        } else {
            $date_from = \Carbon\Carbon::today()->toDateString();
        }

        if (Input::get('date_to')) {
            $date_to = Input::get('date_to');
        } else {
            $date_to = \Carbon\Carbon::today()->toDateString();
        }
        // DB::enableQueryLog();
        // $results = Order::whereDate('created_at', '>=', $date_from)->whereDate('created_at', '<=', $date_to)->with(['warehouse', 'cod_remittances']);

        $results = Order::whereDate('created_at', '>=', $date_from)->whereDate('created_at', '<=', $date_to)->with(['warehouse', 'cod_remittances'])->with(
            array(
                'users' => function ($query) {
                    $query->select('name', 'username', 'id')->with('user_address');
                }
            )
        );

        if ($request->has('del_partner'))
            $results = $results->whereIn('delivery_partner', explode(',', $request->input('del_partner')))->orderBy('created_at', 'desc');

        if ($request->has('customer_name'))
            $results = $results->whereIn('customer_name', explode(',', $request->input('customer_name')))->orderBy('created_at', 'desc');

        if ($request->has('current_status'))
            $results = $results->whereIn('current_status', explode(',', $request->input('current_status')))->orderBy('created_at', 'desc');
        // $results->get();
        // dd(DB::getQueryLog());
        $count = $results->count();
        return Excel::create('orders_data', function ($excel) use ($results, $executionStartTime, $request, $count) {
            $excel->sheet('data', function ($sheet) use ($results, $request) {
                $sheet->prependRow(
                    1,
                    array(
                        'Air waybill No',
                        'Order No',
                        'Delivery Partner AWB',
                        'Delivery Partner',
                        'Weight(kg)',
                        'Length',
                        'Width',
                        'Height',
                        'Updated Weight(kg)',
                        'Updated Length',
                        'Updated Width',
                        'Updated Height',
                        'Payment Mode',
                        'COD Amount',
                        'Declared Value',
                        'Client Name',
                        'Sender Address',
                        'Sender City',
                        'Sender State',
                        'Sender Pincode',
                        'Consignee Name',
                        'Consignee Address',
                        'Consignee City',
                        'Consignee State',
                        'Consignee Pincode',
                        'Consignee Contact',
                        'Item Description',
                        'Updated Item Description',
                        'Quantity',
                        'Current Status',
                        'Mapped Status',
                        'Mapped Code',
                        'Soft Data Upload Date',
                        'Updated Date & Time',
                        'Updated Date',
                        'Delivered On',
                        'In Transit On',
                        'Remarks',
                        'Is RTO',
                        'RTO Lock Date',
                        'Is COD Remitted',
                        'Remit Date',
                        'Transaction ID',
                        'Sys Generated Trans ID',
                        '1st Attempt Date',
                        '1st Attempt Reason',
                        '2nd Attempt Date',
                        '2nd Attempt Reason',
                        '3rd Attempt Date',
                        '3rd Attempt Reason',
                        'Last Attempt Date',
                        'Last Attempt Reason',
                        'Attempt Count',
                        'Order to 1st Attempt ( Ageing )',
                        'Order To Last Attempt ( Ageing )',
                        'Inscan to 1st Attempt ( Ageing )',
                        'Inscan To Last Attempt ( Ageing )',
                        'Last Updated By',
                        'Warehouse',
                        'Reverse Warehouse'
                    )
                );
                $results->chunk(5000, function ($rows) use ($sheet, $request) {
                    // echo "<pre>";
                    // print_r($rows->toArray());
                    // die;
                    foreach ($rows as $row) {
                        $orderDate = \Carbon\Carbon::parse($row->created_at)->toDateString();
                        $orderDate = \Carbon\Carbon::createFromFormat('Y-m-d', $orderDate);

                        // Order to first attempt ageing code starts here
                        if ($row->first_attempt_date == null && $row->mapped_status == 'Delivered') {
                            $lastAttemptDate = \Carbon\Carbon::parse($row->updated_at)->toDateString();
                            $lastAttemptDate = \Carbon\Carbon::createFromFormat('Y-m-d', $lastAttemptDate);
                            $firstAttemptAge = $lastAttemptDate->diffInDays($orderDate);
                        } elseif ($row->first_attempt_date != null) {
                            $lastAttemptDate = \Carbon\Carbon::parse($row->first_attempt_date)->toDateString();
                            $lastAttemptDate = \Carbon\Carbon::createFromFormat('Y-m-d', $lastAttemptDate);
                            $firstAttemptAge = $lastAttemptDate->diffInDays($orderDate);
                        } else {
                            $firstAttemptAge = 'N/A';
                        }
                        // Order to first attempt ageing code ends here

                        // Order to last attempt ageing code starts here
                        if ($row->intransit_on != null && $row->mapped_status == 'Delivered') {
                            $lastAttemptDate = \Carbon\Carbon::parse($row->updated_at)->toDateString();
                            $lastAttemptDate = \Carbon\Carbon::createFromFormat('Y-m-d', $lastAttemptDate);
                            $lastAttemptAge = $lastAttemptDate->diffInDays($orderDate);
                        } elseif ($row->intransit_on != null && $row->last_attempt_date != null) {
                            $lastAttemptDate = \Carbon\Carbon::parse($row->last_attempt_date)->toDateString();
                            $lastAttemptDate = \Carbon\Carbon::createFromFormat('Y-m-d', $lastAttemptDate);
                            $lastAttemptAge = $lastAttemptDate->diffInDays($orderDate);
                        } else {
                            $lastAttemptAge = 'N/A';
                        }
                        // Order to last attempt ageing code ends here

                        // Inscan to first attempt ageing code starts here
                        if ($row->intransit_on != null && $row->first_attempt_date != null) {
                            $inTransitDate = \Carbon\Carbon::parse($row->intransit_on)->toDateString();
                            $inTransitDate = \Carbon\Carbon::createFromFormat('Y-m-d', $inTransitDate);
                            $firstAttemptDate = \Carbon\Carbon::parse($row->first_attempt_date)->toDateString();
                            $firstAttemptDate = \Carbon\Carbon::createFromFormat('Y-m-d', $firstAttemptDate);
                            $inTransitToFirstAttemptAge = $firstAttemptDate->diffInDays($inTransitDate);
                        } elseif ($row->intransit_on != null && $row->first_attempt_date == null && $row->mapped_status == 'Delivered') {
                            $inTransitDate = \Carbon\Carbon::parse($row->intransit_on)->toDateString();
                            $inTransitDate = \Carbon\Carbon::createFromFormat('Y-m-d', $inTransitDate);
                            $firstAttemptDate = \Carbon\Carbon::parse($row->updated_at)->toDateString();
                            $firstAttemptDate = \Carbon\Carbon::createFromFormat('Y-m-d', $firstAttemptDate);
                            $inTransitToFirstAttemptAge = $firstAttemptDate->diffInDays($inTransitDate);
                        } elseif ($row->intransit_on != null && $row->first_attempt_date == null && $row->rto_initiated_on != null) {
                            $inTransitDate = \Carbon\Carbon::parse($row->intransit_on)->toDateString();
                            $inTransitDate = \Carbon\Carbon::createFromFormat('Y-m-d', $inTransitDate);
                            $firstAttemptDate = \Carbon\Carbon::parse($row->rto_initiated_on)->toDateString();
                            $firstAttemptDate = \Carbon\Carbon::createFromFormat('Y-m-d', $firstAttemptDate);
                            $inTransitToFirstAttemptAge = $firstAttemptDate->diffInDays($inTransitDate);
                        } else {
                            $inTransitToFirstAttemptAge = 'N/A';
                        }
                        // Inscan to first attempt ageing code ends here

                        // Inscan to last attempt ageing code starts here
                        if ($row->intransit_on != null && $row->mapped_status == 'Delivered') {
                            $inTransitDate = \Carbon\Carbon::parse($row->intransit_on)->toDateString();
                            $inTransitDate = \Carbon\Carbon::createFromFormat('Y-m-d', $inTransitDate);
                            $lastAttemptDate = \Carbon\Carbon::parse($row->updated_at)->toDateString();
                            $lastAttemptDate = \Carbon\Carbon::createFromFormat('Y-m-d', $lastAttemptDate);
                            $inTransitToLastAttemptAge = $lastAttemptDate->diffInDays($inTransitDate);
                        } elseif ($row->intransit_on != null && $row->last_attempt_date != null) {
                            $inTransitDate = \Carbon\Carbon::parse($row->intransit_on)->toDateString();
                            $inTransitDate = \Carbon\Carbon::createFromFormat('Y-m-d', $inTransitDate);
                            $lastAttemptDate = \Carbon\Carbon::parse($row->last_attempt_date)->toDateString();
                            $lastAttemptDate = \Carbon\Carbon::createFromFormat('Y-m-d', $lastAttemptDate);
                            $inTransitToLastAttemptAge = $lastAttemptDate->diffInDays($inTransitDate);
                        } else {
                            $inTransitToLastAttemptAge = 'N/A';
                        }
                        // Inscan to last attempt ageing code ends here

                        if ($row->rto_initiated) {
                            $isRto = 'Yes';
                        } else {
                            $isRto = 'No';
                        }

                        if ($row->warehouse == '') {
                            $warehouseName = '';
                        } else {
                            $warehouseName = $row->warehouse->warehouse_name;
                        }

                        if ($row->cod_remittances == '') {
                            $isCodRemitted = 'No';
                            $remitDate = '';
                            $remitTransactionId = '';
                            $sysGenremitTransactionId = '';
                        } else {
                            $isCodRemitted = 'Yes';
                            $remitDate = \Carbon\Carbon::parse($row->cod_remittances->remittance_created_date)->toDateString();
                            $remitTransactionId = trim($row->cod_remittances->transaction_id);
                            $sysGenremitTransactionId = trim($row->cod_remittances->sys_gen_trans_id);
                        }

                        if (isset($row->users) && isset($row->users->user_address)) {
                            $senderAddress = trim($row->users->user_address->address);
                            $senderCity = trim($row->users->user_address->city);
                            $senderState = trim($row->users->user_address->state);
                            $senderPincode = trim($row->users->user_address->pincode);
                        } else {
                            $senderAddress = $row->sender_address;
                            $senderCity = $row->sender_city;
                            $senderState = $row->sender_state;
                            $senderPincode = $row->sender_pincode;
                        }

                        if (strtolower(trim($row->payment_mode)) == 'reverse') {
                            $sheet->appendRow(
                                array(
                                    $row->awb,
                                    $row->order_id,
                                    $row->delivery_partner_awb,
                                    $row->delivery_partner,
                                    $row->weight,
                                    $row->length,
                                    $row->width,
                                    $row->height,
                                    $row->updated_weight,
                                    $row->updated_length,
                                    $row->updated_width,
                                    $row->updated_height,
                                    $row->payment_mode,
                                    $row->collectable_value,
                                    $row->price,
                                    $row->customer_name,
                                    $senderAddress,
                                    $senderCity,
                                    $senderState,
                                    $senderPincode,
                                    $row->consignee,
                                    $row->consignee_address,
                                    $row->destination_city,
                                    $row->state,
                                    $row->pincode,
                                    $row->mobile,
                                    $row->item_description,
                                    $row->updated_item_description,
                                    $row->pcs,
                                    $row->current_status,
                                    $row->mapped_status,
                                    $row->mapped_codes,
                                    $row->created_at->format('Y-m-d'),
                                    $row->updated_at,
                                    $row->updated_at->format('Y-m-d'),
                                    $row->delivered_on,
                                    $row->intransit_on,
                                    $row->remarks,
                                    $isRto,
                                    $row->rto_initiated_on,
                                    $isCodRemitted,
                                    $remitDate,
                                    $remitTransactionId,
                                    $sysGenremitTransactionId,
                                    $row->first_attempt_date,
                                    $row->first_attempt_remarks,
                                    $row->second_attempt_date,
                                    $row->second_attempt_remarks,
                                    $row->third_attempt_date,
                                    $row->third_attempt_remarks,
                                    $row->last_attempt_date,
                                    $row->last_attempt_remarks,
                                    $row->no_of_attempts,
                                    $firstAttemptAge,
                                    $lastAttemptAge,
                                    $inTransitToFirstAttemptAge,
                                    $inTransitToLastAttemptAge,
                                    $row->last_updated_by,
                                    $warehouseName,
                                    $row->pickup_location_address

                                    // $row->awb, $row->order_id, $row->delivery_partner_awb, $row->delivery_partner, $row->weight,
                                    // $row->length,
                                    // $row->width,
                                    // $row->height, $row->payment_mode, $row->collectable_value, $row->price, $row->customer_name, $row->users->user_address->address, $row->users->user_address->city, $row->users->user_address->state, $row->users->user_address->pincode, $row->consignee, $row->consignee_address, $row->destination_city, $row->state, $row->pincode, $row->mobile, $row->item_description, $row->pcs, $row->current_status,
                                    // $row->mapped_status,
                                    // $row->mapped_codes, $row->created_at->format('Y-m-d'), $row->updated_at, $row->updated_at->format('Y-m-d'), $row->delivered_on, $row->intransit_on, $row->remarks, $isRto, $row->rto_initiated_on, $isCodRemitted, $remitDate, $remitTransactionId, $sysGenremitTransactionId, $row->first_attempt_date, $row->first_attempt_remarks, $row->second_attempt_date, $row->second_attempt_remarks, $row->third_attempt_date, $row->third_attempt_remarks, $row->last_attempt_date, $row->last_attempt_remarks, $row->no_of_attempts, $firstAttemptAge, $lastAttemptAge, $inTransitToFirstAttemptAge, $inTransitToLastAttemptAge, $row->last_updated_by, $warehouseName
                                )
                            );
                        } else {
                            $sheet->appendRow(
                                array(
                                    $row->awb,
                                    $row->order_id,
                                    $row->delivery_partner_awb,
                                    $row->delivery_partner,
                                    $row->weight,
                                    $row->length,
                                    $row->width,
                                    $row->height,
                                    $row->updated_weight,
                                    $row->updated_length,
                                    $row->updated_width,
                                    $row->updated_height,
                                    $row->payment_mode,
                                    $row->collectable_value,
                                    $row->price,
                                    $row->customer_name,
                                    $senderAddress,
                                    $senderCity,
                                    $senderState,
                                    $senderPincode,
                                    $row->consignee,
                                    $row->consignee_address,
                                    $row->destination_city,
                                    $row->state,
                                    $row->pincode,
                                    $row->mobile,
                                    $row->item_description,
                                    $row->updated_item_description,
                                    $row->pcs,
                                    $row->current_status,
                                    $row->mapped_status,
                                    $row->mapped_codes,
                                    $row->created_at->format('Y-m-d'),
                                    $row->updated_at,
                                    $row->updated_at->format('Y-m-d'),
                                    $row->delivered_on,
                                    $row->intransit_on,
                                    $row->remarks,
                                    $isRto,
                                    $row->rto_initiated_on,
                                    $isCodRemitted,
                                    $remitDate,
                                    $remitTransactionId,
                                    $sysGenremitTransactionId,
                                    $row->first_attempt_date,
                                    $row->first_attempt_remarks,
                                    $row->second_attempt_date,
                                    $row->second_attempt_remarks,
                                    $row->third_attempt_date,
                                    $row->third_attempt_remarks,
                                    $row->last_attempt_date,
                                    $row->last_attempt_remarks,
                                    $row->no_of_attempts,
                                    $firstAttemptAge,
                                    $lastAttemptAge,
                                    $inTransitToFirstAttemptAge,
                                    $inTransitToLastAttemptAge,
                                    $row->last_updated_by,
                                    $warehouseName,
                                    ''

                                    // $row->awb, $row->order_id, $row->delivery_partner_awb, $row->delivery_partner, $row->weight,
                                    // $row->length,
                                    // $row->width,
                                    // $row->height, $row->payment_mode, $row->collectable_value, $row->price, $row->customer_name, $row->users->user_address->address, $row->users->user_address->city, $row->users->user_address->state, $row->users->user_address->pincode, $row->consignee, $row->consignee_address, $row->destination_city, $row->state, $row->pincode, $row->mobile, $row->item_description, $row->pcs, $row->current_status,
                                    // $row->mapped_status,
                                    // $row->mapped_codes, $row->created_at->format('Y-m-d'), $row->updated_at, $row->updated_at->format('Y-m-d'), $row->delivered_on, $row->intransit_on, $row->remarks, $isRto, $row->rto_initiated_on, $isCodRemitted, $remitDate, $remitTransactionId, $sysGenremitTransactionId, $row->first_attempt_date, $row->first_attempt_remarks, $row->second_attempt_date, $row->second_attempt_remarks, $row->third_attempt_date, $row->third_attempt_remarks, $row->last_attempt_date, $row->last_attempt_remarks, $row->no_of_attempts, $firstAttemptAge, $lastAttemptAge, $inTransitToFirstAttemptAge, $inTransitToLastAttemptAge, $row->last_updated_by, $warehouseName
                                )
                            );
                        }
                    } // foreach ($rows as $row) ends here.
                }); // $results->chunk(500, function($rows) use ($sheet) ends here.

                // Add before first row
                $sheet->cells('A1:AS1', function ($cells) {
                    // manipulate the range of cells

                    // Set font
                    $cells->setFont(
                        array(
                            'family' => 'Calibri',
                            'size' => '11',
                            'bold' => true,
                            'background' => 'blue'
                        )
                    );

                    // Set all borders (top, right, bottom, left)
                    $cells->setBorder('solid', 'none', 'none', 'solid');
                });

                // Sets all borders
                $sheet->setAllBorders('thin');

                // Set width for multiple cells
                $sheet->setWidth(
                    array(
                        'A' => 20,
                        'B' => 20,
                        'D' => 20,
                        'E' => 20,
                        'F' => 20,
                        'G' => 20,
                        'H' => 20,
                        'I' => 20,
                        'K' => 20,
                        'L' => 20,
                        'M' => 20,
                        'N' => 20,
                        'O' => 20,
                        'P' => 20,
                        'Q' => 20,
                        'R' => 20,
                        'S' => 20,
                        'T' => 20,
                        'U' => 50,
                        'W' => 28,
                        'X' => 20,
                        'Y' => 50,
                        'Z' => 20,
                        'AA' => 20,
                        'AB' => 20,
                        'AC' => 20,
                        'AD' => 40,
                        'AE' => 40,
                        'AF' => 40,
                        'AG' => 70,
                        'AH' => 40,
                        'AI' => 40,
                    )
                );
            }); // $excel->sheet('consignments', function($sheet) use ($results) ends here.
            $executionEndTime = microtime(true);
            $seconds = $executionEndTime - $executionStartTime;
            //Log::info('Export order script took ' . $seconds . ' secs to execute.');
            $logMsg = $count . ' orders exported. List order export script took ' . $seconds . ' secs to execute.';
            $log = [$logMsg];
            $orderLog = new Logger('Orders');
            $orderLog->pushHandler(new StreamHandler(storage_path('app/logs/list_order_export.log')), Logger::INFO);
            $orderLog->info('Orders Export', $log);
        })->download('csv'); // Excel::create('hub_shipments_data', function($excel) use ($results,$executionStartTime) ends here.

    }

    public function bulkDelete()
    {
        return view('orders.bulkDelete');
    }

    public function doBulkDelete(Request $request)
    {
        //die("faraz");
        $deletedata = preg_split("/\r\n|\n|\r/", trim($request->deletedata));
        foreach ($deletedata as $data) {

            $order = Order::where('awb', $data)->first();

            if ($order) {
                $order->order_updates()->forceDelete();
                $order->forceDelete();
            }
        }
        //die("khan");
        return redirect()->back()->with('success_message', 'All Deleted!!');
    }

    public function listManifest(Request $request)
    {

        $date = \Carbon\Carbon::today()->subDays(30)->toDateString();
        $del_partners = Order::select('delivery_partner')->distinct()->where('current_status', 'Booked')->whereDate('created_at', '>=', $date)->get();
        $warehouses = Warehouse::where('is_active', 1)->get();
        $results = Order::where('current_status', 'Booked')->with('warehouse')->whereDate('created_at', '>=', $date);

        if ($request->has('del_partner'))
            $results = $results->where('delivery_partner', $request->del_partner)->orderBy('updated_at', 'desc');
        if ($request->has('warehouse'))
            $results = $results->where('warehouse_id', $request->warehouse)->orderBy('updated_at', 'desc');

        $consignments = $results->paginate(1000);
        //dd(DB::getQuyteryLog());
        return view('orders.manifest', compact('consignments', 'del_partners', 'warehouses'));
    }

    public function doPrintManifest(Request $request)
    {
        //print_r($request->all());
        // echo $request->action;
        // die;

        if ($request->action === 'Print') {
            //die("faraz");
            if (isset($request->dpAssign)) {
                $orders = Order::whereIn('id', $request->dpAssign)->get();

                foreach ($orders as &$val) {
                    if (strpos($val->delivery_partner, 'Nimbus Post - ') !== false) {
                        $val->delivery_partner = str_replace("Nimbus Post - ", "", $val->delivery_partner);
                    }
                }
                $data['orders'] = $orders;

                $customPaper = array(0, 0, 867.00, 583.80);

                $pdf = PDF::loadView('orders.my-manifest-view', $data)->setPaper($customPaper, 'landscape');

                //$pdf->setOption(['dpi' => 150, 'defaultFont' => 'sans-serif']);

                return $pdf->download('manifest.pdf');
            } else {
                return "no order were selected";
            }
        } else {

            if (isset($request->dpAssign)) {
                $columns = [
                    'awb',
                    'delivery_partner_awb',
                    'delivery_partner',
                    'created_at',
                    // 'payment_mode',
                    // 'price',
                    // 'item_description',
                    // 'weight',
                    // 'destination_city'
                ];

                $data = Order::whereIn('id', $request->dpAssign)->get($columns)->toArray();


                // echo "<pre>";
                // print_r($data);
                // die;

                $i = 1;

                foreach ($data as &$val) {
                    $temp = array('S.No.' => $i);
                    $val = $temp + $val;
                    if (strpos($val['delivery_partner'], 'Nimbus Post - ') !== false) {
                        $val['delivery_partner'] = str_replace("Nimbus Post - ", "", $val['delivery_partner']);
                    }
                    $val['created_at'] = \Carbon\Carbon::parse($val['created_at'])->format('d-m-Y');
                    $i++;
                }

                // echo "<pre>";
                // print_r($data);
                // die;

                return Excel::create('manifest_data', function ($excel) use ($data) {
                    $excel->sheet('data', function ($sheet) use ($data) {
                        //$sheet->fromArray($data);

                        $sheet->fromArray($data, null, 'A2', false, false);

                        $now = \Carbon\Carbon::now()->format('d-m-Y');
                        // Add before first row
                        $sheet->prependRow(
                            1,
                            array(
                                "Jangoes Manifest Generated on: $now"
                            )
                        );
                        $sheet->mergeCells('A1:G1');
                        $sheet->setHeight(1, 50);

                        $sheet->cells('A1:D1', function ($cells) {

                            // manipulate the range of cells

                            // Set font
                            $cells->setFont(
                                array(
                                    'family' => 'Arial',
                                    'size' => '16',
                                    'bold' => true,
                                    'background' => 'blue'
                                )
                            );

                            $cells->setAlignment('center');
                            $cells->setValignment('center');

                            // Set all borders (top, right, bottom, left)
                            $cells->setBorder('solid', 'none', 'none', 'solid');
                        });

                        $sheet->appendRow(
                            2,
                            array(
                                'S.No.',
                                'AWB',
                                'DP AWB',
                                'Courier Name',
                                'Date',
                                //'Payment Mode',
                                // 'Amount',
                                // 'Contents',
                                // 'Weight',
                                // 'Destination City'

                            )
                        );

                        $sheet->cells('A2:E2', function ($cells) {

                            // manipulate the range of cells

                            // Set font
                            $cells->setFont(
                                array(
                                    'family' => 'Calibri',
                                    'size' => '11',
                                    'bold' => true,
                                    'background' => 'blue'
                                )
                            );

                            // Set all borders (top, right, bottom, left)
                            $cells->setBorder('solid', 'none', 'none', 'solid');
                        });
                    });
                })->download('xlsx');
            } else {
                return "no order were selected";
            }
        }
    }

    public function orderStatusUpdate(Request $request)
    {
        if ($request->isMethod('post')) {
            //echo "<pre>";print_r($request->all());die;
            $awbs = array_map("trim", preg_split("/(\r\n|\n|\r)/", $request->awbs));
            $success = $notfounds = $errorMsgs = array();
            foreach ($awbs as $awb) {
                $statuses = [];
                $order = Order::where('awb', $awb)->with([
                    'order_updates' => function ($query) {
                        $query->select('order_id', 'current_status');
                    }
                ])->first();
                if ($order) {
                    foreach ($order->order_updates as $order_update) {
                        $statuses[] = $order_update->current_status;
                    }
                    $statuses = array_unique($statuses);
                    switch ($request->status) {
                        case 'Booked':
                            # code...                            
                            $orderUpdate = new orderUpdate();
                            $orderUpdate->createUntouched([
                                'order_id' => $order->id,
                                'location' => Auth::user()->username,
                                'last_updated_by' => Auth::user()->username,
                                'current_status' => 'Booked',
                                'remarks' => 'Order booked',
                                'created_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'updated_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $order->updateUntouched([
                                'last_updated_on' => \Carbon\Carbon::now()->toDateString(),
                                'last_updated_by' => Auth::user()->username,
                                'current_status' => 'Booked',
                                'mapped_status' => 'Booked',
                                'mapped_codes' => 'PENP',
                                'remarks' => 'Order booked',
                                'no_of_attempts' => '0',
                                'updated_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $success[$awb] = 'Status updated';
                            break;
                        case 'Not Picked/Not Handed Over':
                            # code...
                            $orderUpdate = new orderUpdate();
                            $orderUpdate->createUntouched([
                                'order_id' => $order->id,
                                'location' => Auth::user()->username,
                                'last_updated_by' => Auth::user()->username,
                                'current_status' => 'Not Picked/Not Handed Over',
                                'remarks' => 'Not Picked/Not Handed Over',
                                'created_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'updated_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $order->updateUntouched([
                                'last_updated_on' => \Carbon\Carbon::now()->toDateString(),
                                'last_updated_by' => Auth::user()->username,
                                'current_status' => 'Not Picked/Not Handed Over',
                                'mapped_status' => 'Not Picked/Not Handed Over',
                                'mapped_codes' => 'PENP',
                                'remarks' => 'Not Picked/Not Handed Over',
                                'no_of_attempts' => '0',
                                'updated_at' => $request->delivered_date_time,
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $success[$awb] = 'Status updated';

                            break;
                        case 'In Transit':
                            # code...
                            $orderUpdate = new orderUpdate();
                            $orderUpdate->createUntouched([
                                'order_id' => $order->id,
                                'location' => Auth::user()->username,
                                'last_updated_by' => Auth::user()->username,
                                'current_status' => 'In Transit',
                                'remarks' => 'In Transit',
                                'created_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'updated_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $order->updateUntouched([
                                'last_updated_on' => \Carbon\Carbon::now()->toDateString(),
                                'last_updated_by' => Auth::user()->username,
                                'current_status' => 'In Transit',
                                'mapped_status' => 'In Transit',
                                'mapped_codes' => 'IT',
                                'remarks' => 'In Transit',
                                'no_of_attempts' => '0',
                                'updated_at' => $request->delivered_date_time,
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $success[$awb] = 'Status updated';

                            break;
                        case 'Out For Delivery':
                            # code...
                            $orderUpdate = new orderUpdate();
                            $orderUpdate->createUntouched([
                                'order_id' => $order->id,
                                'location' => $order->destination_city,
                                'last_updated_by' => $order->destination_city,
                                'current_status' => 'Out For Delivery',
                                'remarks' => 'Out For Delivery',
                                'created_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'updated_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $order->updateUntouched([
                                'last_updated_on' => \Carbon\Carbon::now()->toDateString(),
                                'last_updated_by' => $order->destination_city,
                                'current_status' => 'Out For Delivery',
                                'mapped_status' => 'Out For Delivery',
                                'mapped_codes' => 'OFD',
                                'remarks' => 'Out For Delivery',
                                'no_of_attempts' => '0',
                                'updated_at' => $request->delivered_date_time,
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $success[$awb] = 'Status updated';

                            break;
                        case 'Delivered':
                            # code...
                            $orderUpdate = new orderUpdate();
                            $orderUpdate->createUntouched([
                                'order_id' => $order->id,
                                'location' => $order->destination_city,
                                'last_updated_by' => $order->destination_city,
                                'current_status' => 'Delivered',
                                'remarks' => 'Delivered',
                                'created_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'updated_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $order->updateUntouched([
                                'last_updated_on' => \Carbon\Carbon::now()->toDateString(),
                                'last_updated_by' => $order->destination_city,
                                'current_status' => 'Delivered',
                                'mapped_status' => 'Delivered',
                                'mapped_codes' => 'DLVD',
                                'remarks' => 'Delivered',
                                'no_of_attempts' => '1',
                                'updated_at' => $request->delivered_date_time,
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $success[$awb] = 'Status updated';

                            break;
                        case 'Undelivered':
                            # code...
                            $orderUpdate = new orderUpdate();
                            $orderUpdate->createUntouched([
                                'order_id' => $order->id,
                                'location' => $order->destination_city,
                                'last_updated_by' => $order->destination_city,
                                'current_status' => 'Undelivered',
                                'remarks' => 'Undelivered',
                                'created_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'updated_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $order->updateUntouched([
                                'last_updated_on' => \Carbon\Carbon::now()->toDateString(),
                                'last_updated_by' => $order->destination_city,
                                'current_status' => 'Undelivered',
                                'mapped_status' => 'Undelivered',
                                'mapped_codes' => 'NDR',
                                'remarks' => 'Undelivered',
                                'no_of_attempts' => '1',
                                'updated_at' => $request->delivered_date_time,
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $success[$awb] = 'Status updated';

                            break;
                        case 'RTO In Transit':
                            # code...
                            $orderUpdate = new orderUpdate();
                            $orderUpdate->createUntouched([
                                'order_id' => $order->id,
                                'location' => $order->destination_city,
                                'last_updated_by' => $order->destination_city,
                                'current_status' => 'RTO In Transit',
                                'remarks' => 'RTO In Transit',
                                'created_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'updated_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $order->updateUntouched([
                                'last_updated_on' => \Carbon\Carbon::now()->toDateString(),
                                'last_updated_by' => $order->destination_city,
                                'current_status' => 'RTO In Transit',
                                'mapped_status' => 'RTO In Transit',
                                'mapped_codes' => 'RTI',
                                'remarks' => 'RTO In Transit',
                                'updated_at' => $request->delivered_date_time,
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $success[$awb] = 'Status updated';

                            break;
                        case 'RTO Delivered':
                            # code...
                            $orderUpdate = new orderUpdate();
                            $orderUpdate->createUntouched([
                                'order_id' => $order->id,
                                'location' => $order->destination_city,
                                'last_updated_by' => $order->destination_city,
                                'current_status' => 'RTO Delivered',
                                'remarks' => 'RTO Delivered',
                                'created_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'updated_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $order->updateUntouched([
                                'last_updated_on' => \Carbon\Carbon::now()->toDateString(),
                                'last_updated_by' => $order->destination_city,
                                'current_status' => 'RTO Delivered',
                                'mapped_status' => 'RTO Delivered',
                                'mapped_codes' => 'RTD',
                                'remarks' => 'RTO Delivered',
                                'updated_at' => $request->delivered_date_time,
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $success[$awb] = 'Status updated';

                            break;
                        case 'Lost':
                            # code...
                            $orderUpdate = new orderUpdate();
                            $orderUpdate->createUntouched([
                                'order_id' => $order->id,
                                'location' => $order->destination_city,
                                'last_updated_by' => $order->destination_city,
                                'current_status' => 'Lost',
                                'remarks' => 'Lost',
                                'created_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'updated_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $order->updateUntouched([
                                'last_updated_on' => \Carbon\Carbon::now()->toDateString(),
                                'last_updated_by' => $order->destination_city,
                                'current_status' => 'Lost',
                                'mapped_status' => 'Lost',
                                'mapped_codes' => 'LOST',
                                'remarks' => 'Lost',
                                'updated_at' => $request->delivered_date_time,
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $success[$awb] = 'Status updated';

                            break;
                        case 'Damaged':
                            # code...
                            $orderUpdate = new orderUpdate();
                            $orderUpdate->createUntouched([
                                'order_id' => $order->id,
                                'location' => $order->destination_city,
                                'last_updated_by' => $order->destination_city,
                                'current_status' => 'Damaged',
                                'remarks' => 'Damaged',
                                'created_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'updated_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $order->updateUntouched([
                                'last_updated_on' => \Carbon\Carbon::now()->toDateString(),
                                'last_updated_by' => $order->destination_city,
                                'current_status' => 'Damaged',
                                'mapped_status' => 'Damaged',
                                'mapped_codes' => 'DMGD',
                                'remarks' => 'Damaged',
                                'updated_at' => $request->delivered_date_time,
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $success[$awb] = 'Status updated';

                            break;
                        case 'Unclaimed Goods':
                            # code...
                            $orderUpdate = new orderUpdate();
                            $orderUpdate->createUntouched([
                                'order_id' => $order->id,
                                'location' => $order->destination_city,
                                'last_updated_by' => $order->destination_city,
                                'current_status' => 'Unclaimed Goods',
                                'remarks' => 'Unclaimed Goods',
                                'created_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'updated_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $order->updateUntouched([
                                'last_updated_on' => \Carbon\Carbon::now()->toDateString(),
                                'last_updated_by' => $order->destination_city,
                                'current_status' => 'Unclaimed Goods',
                                'mapped_status' => 'Unclaimed Goods',
                                'mapped_codes' => 'UNCG',
                                'remarks' => 'Unclaimed Goods',
                                'updated_at' => $request->delivered_date_time,
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $success[$awb] = 'Status updated';

                            break;
                        case 'RVP Pickup Done':
                            # code...
                            $orderUpdate = new orderUpdate();
                            $orderUpdate->createUntouched([
                                'order_id' => $order->id,
                                'location' => $order->destination_city,
                                'last_updated_by' => $order->destination_city,
                                'current_status' => 'RVP Pickup Done',
                                'remarks' => 'RVP Pickup Done',
                                'created_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'updated_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $order->updateUntouched([
                                'last_updated_on' => \Carbon\Carbon::now()->toDateString(),
                                'last_updated_by' => $order->destination_city,
                                'current_status' => 'RVP Pickup Done',
                                'mapped_status' => 'RVP Pickup Done',
                                'mapped_codes' => 'RVPD',
                                'remarks' => 'RVP Pickup Done',
                                'updated_at' => $request->delivered_date_time,
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $success[$awb] = 'Status updated';

                            break;
                        case 'RVP Pickup Not Ready':
                            # code...
                            $orderUpdate = new orderUpdate();
                            $orderUpdate->createUntouched([
                                'order_id' => $order->id,
                                'location' => $order->destination_city,
                                'last_updated_by' => $order->destination_city,
                                'current_status' => 'RVP Pickup Not Ready',
                                'remarks' => 'RVP Pickup Not Ready',
                                'created_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'updated_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $order->updateUntouched([
                                'last_updated_on' => \Carbon\Carbon::now()->toDateString(),
                                'last_updated_by' => $order->destination_city,
                                'current_status' => 'RVP Pickup Not Ready',
                                'mapped_status' => 'RVP Pickup Not Ready',
                                'mapped_codes' => 'RVPNR',
                                'remarks' => 'RVP Pickup Not Ready',
                                'updated_at' => $request->delivered_date_time,
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $success[$awb] = 'Status updated';

                            break;
                        case 'RVP Pickup Rescheduled by Customer':
                            # code...
                            $orderUpdate = new orderUpdate();
                            $orderUpdate->createUntouched([
                                'order_id' => $order->id,
                                'location' => $order->destination_city,
                                'last_updated_by' => $order->destination_city,
                                'current_status' => 'RVP Pickup Rescheduled by Customer',
                                'remarks' => 'RVP Pickup Rescheduled by Customer',
                                'created_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'updated_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $order->updateUntouched([
                                'last_updated_on' => \Carbon\Carbon::now()->toDateString(),
                                'last_updated_by' => $order->destination_city,
                                'current_status' => 'RVP Pickup Rescheduled by Customer',
                                'mapped_status' => 'RVP Pickup Rescheduled by Customer',
                                'mapped_codes' => 'RVPR',
                                'remarks' => 'RVP Pickup Rescheduled by Customer',
                                'updated_at' => $request->delivered_date_time,
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $success[$awb] = 'Status updated';

                            break;
                        case 'RVP Pickup Pending':
                            # code...
                            $orderUpdate = new orderUpdate();
                            $orderUpdate->createUntouched([
                                'order_id' => $order->id,
                                'location' => $order->destination_city,
                                'last_updated_by' => $order->destination_city,
                                'current_status' => 'RVP Pickup Pending',
                                'remarks' => 'RVP Pickup Pending',
                                'created_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'updated_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $order->updateUntouched([
                                'last_updated_on' => \Carbon\Carbon::now()->toDateString(),
                                'last_updated_by' => $order->destination_city,
                                'current_status' => 'RVP Pickup Pending',
                                'mapped_status' => 'RVP Pickup Pending',
                                'mapped_codes' => 'RVPP',
                                'remarks' => 'RVP Pickup Pending',
                                'updated_at' => $request->delivered_date_time,
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $success[$awb] = 'Status updated';

                            break;
                        case 'RVP Cancelled By Customer':
                            # code...
                            $orderUpdate = new orderUpdate();
                            $orderUpdate->createUntouched([
                                'order_id' => $order->id,
                                'location' => $order->destination_city,
                                'last_updated_by' => $order->destination_city,
                                'current_status' => 'RVP Cancelled By Customer',
                                'remarks' => 'RVP Cancelled By Customer',
                                'created_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'updated_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $order->updateUntouched([
                                'last_updated_on' => \Carbon\Carbon::now()->toDateString(),
                                'last_updated_by' => $order->destination_city,
                                'current_status' => 'RVP Cancelled By Customer',
                                'mapped_status' => 'RVP Cancelled By Customer',
                                'mapped_codes' => 'RVCN',
                                'remarks' => 'RVP Cancelled By Customer',
                                'updated_at' => $request->delivered_date_time,
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $success[$awb] = 'Status updated';

                            break;
                        case 'RVP Delivered':
                            # code...
                            $orderUpdate = new orderUpdate();
                            $orderUpdate->createUntouched([
                                'order_id' => $order->id,
                                'location' => $order->destination_city,
                                'last_updated_by' => $order->destination_city,
                                'current_status' => 'RVP Delivered',
                                'remarks' => 'RVP Delivered',
                                'created_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'updated_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $order->updateUntouched([
                                'last_updated_on' => \Carbon\Carbon::now()->toDateString(),
                                'last_updated_by' => $order->destination_city,
                                'current_status' => 'RVP Delivered',
                                'mapped_status' => 'RVP Delivered',
                                'mapped_codes' => 'RVDL',
                                'remarks' => 'RVP Delivered',
                                'updated_at' => $request->delivered_date_time,
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $success[$awb] = 'Status updated';

                            break;
                        case 'RVP Non Serviceable':
                            # code...
                            $orderUpdate = new orderUpdate();
                            $orderUpdate->createUntouched([
                                'order_id' => $order->id,
                                'location' => $order->destination_city,
                                'last_updated_by' => $order->destination_city,
                                'current_status' => 'RVP Non Serviceable',
                                'remarks' => 'RVP Non Serviceable',
                                'created_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'updated_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $order->updateUntouched([
                                'last_updated_on' => \Carbon\Carbon::now()->toDateString(),
                                'last_updated_by' => $order->destination_city,
                                'current_status' => 'RVP Non Serviceable',
                                'mapped_status' => 'RVP Non Serviceable',
                                'mapped_codes' => 'RVNS',
                                'remarks' => 'RVP Non Serviceable',
                                'updated_at' => $request->delivered_date_time,
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $success[$awb] = 'Status updated';

                            break;
                        case 'RVP Reached Maximum Attempt Count':
                            # code...
                            $orderUpdate = new orderUpdate();
                            $orderUpdate->createUntouched([
                                'order_id' => $order->id,
                                'location' => $order->destination_city,
                                'last_updated_by' => $order->destination_city,
                                'current_status' => 'RVP Reached Maximum Attempt Count',
                                'remarks' => 'RVP Reached Maximum Attempt Count',
                                'created_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'updated_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $order->updateUntouched([
                                'last_updated_on' => \Carbon\Carbon::now()->toDateString(),
                                'last_updated_by' => $order->destination_city,
                                'current_status' => 'RVP Reached Maximum Attempt Count',
                                'mapped_status' => 'RVP Reached Maximum Attempt Count',
                                'mapped_codes' => 'RVMA',
                                'remarks' => 'RVP Reached Maximum Attempt Count',
                                'updated_at' => $request->delivered_date_time,
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $success[$awb] = 'Status updated';

                            break;
                        case 'RVP Not Picked Up':
                            # code...
                            $orderUpdate = new orderUpdate();
                            $orderUpdate->createUntouched([
                                'order_id' => $order->id,
                                'location' => $order->destination_city,
                                'last_updated_by' => $order->destination_city,
                                'current_status' => 'RVP Not Picked Up',
                                'remarks' => 'RVP Not Picked Up',
                                'created_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'updated_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $order->updateUntouched([
                                'last_updated_on' => \Carbon\Carbon::now()->toDateString(),
                                'last_updated_by' => $order->destination_city,
                                'current_status' => 'RVP Not Picked Up',
                                'mapped_status' => 'RVP Not Picked Up',
                                'mapped_codes' => 'RVPKD',
                                'remarks' => 'RVP Not Picked Up',
                                'updated_at' => $request->delivered_date_time,
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $success[$awb] = 'Status updated';

                            break;
                        case 'RVP Cancelled':
                            # code...
                            $orderUpdate = new orderUpdate();
                            $orderUpdate->createUntouched([
                                'order_id' => $order->id,
                                'location' => $order->destination_city,
                                'last_updated_by' => $order->destination_city,
                                'current_status' => 'RVP Cancelled',
                                'remarks' => 'RVP Cancelled',
                                'created_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'updated_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $order->updateUntouched([
                                'last_updated_on' => \Carbon\Carbon::now()->toDateString(),
                                'last_updated_by' => $order->destination_city,
                                'current_status' => 'RVP Cancelled',
                                'mapped_status' => 'RVP Cancelled',
                                'mapped_codes' => 'RVCN',
                                'remarks' => 'RVP Cancelled',
                                'updated_at' => $request->delivered_date_time,
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $success[$awb] = 'Status updated';

                            break;
                        case 'Customer Not Responding / Not Reachable':
                            # code...
                            $orderUpdate = new orderUpdate();
                            $orderUpdate->createUntouched([
                                'order_id' => $order->id,
                                'location' => $order->destination_city,
                                'last_updated_by' => $order->destination_city,
                                'current_status' => 'Customer Not Responding / Not Reachable',
                                'remarks' => 'Customer Not Responding / Not Reachable',
                                'created_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'updated_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $order->updateUntouched([
                                'last_updated_on' => \Carbon\Carbon::now()->toDateString(),
                                'last_updated_by' => $order->destination_city,
                                'current_status' => 'Customer Not Responding / Not Reachable',
                                'mapped_status' => 'Customer Not Responding / Not Reachable',
                                'mapped_codes' => 'RVCNR',
                                'remarks' => 'Customer Not Responding / Not Reachable',
                                'updated_at' => $request->delivered_date_time,
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $success[$awb] = 'Status updated';

                            break;
                        case 'Wrong Number / Switched Off':
                            # code...
                            $orderUpdate = new orderUpdate();
                            $orderUpdate->createUntouched([
                                'order_id' => $order->id,
                                'location' => $order->destination_city,
                                'last_updated_by' => $order->destination_city,
                                'current_status' => 'Wrong Number / Switched Off',
                                'remarks' => 'Wrong Number / Switched Off',
                                'created_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'updated_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $order->updateUntouched([
                                'last_updated_on' => \Carbon\Carbon::now()->toDateString(),
                                'last_updated_by' => $order->destination_city,
                                'current_status' => 'Wrong Number / Switched Off',
                                'mapped_status' => 'Wrong Number / Switched Off',
                                'mapped_codes' => 'RVWN',
                                'remarks' => 'Wrong Number / Switched Off',
                                'updated_at' => $request->delivered_date_time,
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $success[$awb] = 'Status updated';

                            break;
                        
                        case 'Pincode Non Serviceable':
                            # code...
                            $orderUpdate = new orderUpdate();
                            $orderUpdate->createUntouched([
                                'order_id' => $order->id,
                                'location' => $order->destination_city,
                                'last_updated_by' => $order->destination_city,
                                'current_status' => 'Pincode Non Serviceable',
                                'remarks' => 'Pincode Non Serviceable',
                                'created_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'updated_at' => \Carbon\Carbon::parse($request->delivered_date_time)->toDateTimeString(),
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $order->updateUntouched([
                                'last_updated_on' => \Carbon\Carbon::now()->toDateString(),
                                'last_updated_by' => $order->destination_city,
                                'current_status' => 'Pincode Non Serviceable',
                                'mapped_status' => 'Pincode Non Serviceable',
                                'mapped_codes' => 'RVPNS',
                                'remarks' => 'Pincode Non Serviceable',
                                'updated_at' => $request->delivered_date_time,
                                'actual_updated_time' => \Carbon\Carbon::now()
                            ]);
                            $success[$awb] = 'Status updated';

                            break;    
                        default:
                        # code...                            break;
                    }
                } else {
                    $notfounds[$awb] = 'Not Found';
                }
            }
            return view('order-updates.index', compact('success', 'notfounds', 'errorMsgs'));
        }
        return view('order-updates.index');
    }

    public function showOrderHistory($id)
    {
        if (Gate::allows('isMaster')) {
            $consignment = Order::with('order_updates')->findorFail($id);
            return view('orders.showOrderHistory', compact('consignment'));
        }

        if (Gate::denies('isMaster', Auth::user())) {
            return "Sorry, you are not authorized to view this page.";
        }
    }

    public function editOrderHistory($id)
    {
        if (Gate::allows('isMaster', Auth::user())) {
            $consignment = OrderUpdate::with('order')->findorFail($id);
            $statuses = StatusMapping::distinct()->orderBy('our_status')->get(['our_status']);
            //$remarks = StatusMapping::distinct()->orderBy('dp_status')->get(['dp_status']);
            $remarks = DB::select("SELECT DISTINCT dp_status FROM status_mappings WHERE dp_status NOT REGEXP '[0-9]+' order by dp_status");
            return view('orders.editOrderHistory', compact('consignment', 'statuses', 'remarks'));
        }

        if (Gate::denies('isMaster', Auth::user())) {
            return "Sorry, you are not authorized to view this page.";
        }
    }

    public function updateOrderHistory(Request $request, $id)
    {
        //echo "<pre>";print_r($id);die;
        $consignment = OrderUpdate::with('order')->findorFail($id);
        $orderUpdates = OrderUpdate::where('order_id', $consignment->order_id)->latest('id')->first();
        //die($orderUpdates->current_status);
        if ($orderUpdates->id == $id) {
            $mapped_code = StatusMapping::where('our_status', $request->current_status)->first();
            if ($mapped_code) {
                $mapped_code = $mapped_code->our_codes;
            } else {
                $mapped_code = 'OTH';
            }
            $consignment->order->updateUntouched([
                'current_status' => $request->current_status,
                'mapped_status' => $request->current_status,
                'mapped_codes' => $mapped_code,
                'last_updated_by' => $request->last_updated_by,
                'remarks' => $request->remarks,
            ]);
        }
        $consignment->updateUntouched($request->all());
        return redirect('/show-order-history/' . $consignment->order_id)->with('success', 'Record Updated Successfully!!');
    }

    public function createWalkinOrder()
    {
        $customers = User::select('name', 'username')->where('user_type', '5')->where('is_active', '1')->where('is_searchable', '1')->where('is_aggr', '1')->orderBy('name')->get();
        return view('orders.createWalkIn', compact('customers'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function storeWalkinOrder(Request $request)
    {
        if (trim($request->awb) == '') {
            if ($request->payment_mode == 'COD') {
                $awb = 'JNGC' . substr(hexdec(uniqid()), 0, 8);
            } else {
                $awb = 'JNGP' . substr(hexdec(uniqid()), 0, 8);
            }
        } else {
            $awb = strtoupper(trim($request->awb));
        }
        $data = [
            "awb" => $awb,
            "order_id" => strtoupper(trim($request->order_id)),
            "customer_name" => 'Walk-In',
            "item_description" => trim($request->item_description),
            "sender_name" => ucwords(strtolower(trim($request->sender))),
            "sender_address" => ucwords(strtolower(trim($request->sender_address))),
            "sender_city" => ucwords(strtolower(trim($request->sender_city))),
            "sender_pincode" => trim($request->sender_pincode),
            "sender_state" => ucwords(strtolower(trim($request->sender_state))),
            "sender_mobile" => trim($request->sender_mobile),
            "consignee" => ucwords(strtolower(trim($request->consignee))),
            "consignee_address" => ucwords(strtolower(trim($request->consignee_address))),
            "destination_city" => ucwords(strtolower(trim($request->destination_city))),
            "pincode" => trim($request->pincode),
            "state" => ucwords(strtolower(trim($request->state))),
            "mobile" => trim($request->mobile),
            "payment_mode" => $request->payment_mode,
            "collectable_value" => ($request->payment_mode == 'COD') ? trim($request->collectable_value) : '0',
            "price" => trim($request->price),
            "pcs" => trim($request->pcs),
            "weight" => trim($request->weight),
            "length" => trim($request->length),
            "width" => trim($request->width),
            "height" => trim($request->height),
            "current_status" => 'Soft Data Upload',
            "last_updated_by" => Auth::user()->username,
            "last_updated_on" => \Carbon\Carbon::now()->toDateString(),
        ];

        Order::create($data);
        return redirect('orders?customer_name%5B%5D=Walk-In');
    }

    public function doPrintWalkinReceipt(Request $request)
    {
        ini_set('max_execution_time', 0);
        ini_set('memory_limit', '-1');

        if (isset($request->conId)) {
            $order = Order::findOrFail($request->conId);
            $data['order'] = $order;
            $customPaper = array(0, 0, 867.00, 583.80);
            $pdf = PDF::loadView('orders.walkinOrderReceipt', $data)->setPaper($customPaper, 'landscape');
            //$pdf->setOption(['dpi' => 150, 'defaultFont' => 'sans-serif']);
            return $pdf->download('walkin_order_receipt.pdf');
        } else {
            return "no order were selected";
        }
    }
}
