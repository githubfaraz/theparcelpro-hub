@extends('layouts.app')

@section('content')
<div class="container-fluid" style="margin-top:110px;">
    <div class="row">
        <div class="col-md-12">
            <div class="panel panel-default">
                <div class="panel-heading">
                    <h3 class="panel-title">Wallet Transaction History</h3>
                    <div class="pull-right">
                        <strong>Current Balance: ₹{{ number_format($wallet->balance, 2) }}</strong>
                    </div>
                    <div class="clearfix"></div>
                </div>
                <div class="panel-body">
                    <div class="row">
                        <div class="col-md-12">
                            <a href="{{ url('/wallet') }}" class="btn btn-default">← Back to Wallet</a>
                        </div>
                    </div>
                    <br>

                    <form method="GET" action="{{ url('/wallet/transactions') }}" class="form-inline">
                        <div class="form-group">
                            <label for="type">Type:</label>
                            <select name="type" id="type" class="form-control">
                                <option value="">All</option>
                                <option value="credit" {{ request('type') == 'credit' ? 'selected' : '' }}>Credit</option>
                                <option value="debit" {{ request('type') == 'debit' ? 'selected' : '' }}>Debit</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="date_from">From:</label>
                            <input type="date" name="date_from" id="date_from" class="form-control" value="{{ request('date_from') }}">
                        </div>
                        <div class="form-group">
                            <label for="date_to">To:</label>
                            <input type="date" name="date_to" id="date_to" class="form-control" value="{{ request('date_to') }}">
                        </div>
                        <button type="submit" class="btn btn-primary">Filter</button>
                        <a href="{{ url('/wallet/transactions') }}" class="btn btn-default">Clear</a>
                    </form>
                    <br>

                    @if($transactions->count() > 0)
                        <div class="table-responsive">
                            <table class="table table-striped table-bordered">
                                <thead>
                                    <tr>
                                        <th>Date & Time</th>
                                        <th>Type</th>
                                        <th>Amount</th>
                                        <th>Description</th>
                                        <th>Reference ID</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($transactions as $transaction)
                                    <tr>
                                        <td>{{ $transaction->created_at->format('d/m/Y H:i:s') }}</td>
                                        <td>
                                            <span class="label label-{{ $transaction->type == 'credit' ? 'success' : 'warning' }}">
                                                {{ ucfirst($transaction->type) }}
                                            </span>
                                        </td>
                                        <td class="text-{{ $transaction->type == 'credit' ? 'success' : 'danger' }}">
                                            <strong>{{ $transaction->type == 'credit' ? '+' : '-' }}₹{{ number_format($transaction->amount, 2) }}</strong>
                                        </td>
                                        <td>{{ $transaction->description }}</td>
                                        <td>{{ $transaction->reference_id ?: '-' }}</td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        <div class="text-center">
                            {{ $transactions->appends(request()->query())->links() }}
                        </div>
                    @else
                        <div class="alert alert-info">
                            <strong>No transactions found.</strong> 
                            @if(request()->has('type') || request()->has('date_from') || request()->has('date_to'))
                                Try adjusting your filters.
                            @else
                                Start using your wallet to see transactions here.
                            @endif
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
