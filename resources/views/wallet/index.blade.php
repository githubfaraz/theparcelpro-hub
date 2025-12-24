@extends('layouts.app')

@section('content')
<div class="container-fluid" style="margin-top:110px;">
    <div class="row">
        <div class="col-md-12">
            <div class="panel panel-default">
                <div class="panel-heading">
                    <h3 class="panel-title">Wallet Management</h3>
                </div>
                <div class="panel-body">
                    @if (session('success'))
                        <div class="alert alert-success">
                            {{ session('success') }}
                        </div>
                    @endif

                    @if (session('error'))
                        <div class="alert alert-danger">
                            {{ session('error') }}
                        </div>
                    @endif

                    @if(Auth::user()->user_type == 1 || Auth::user()->user_type == 7)
                    <div class="row">
                        <div class="col-md-12">
                            <div class="panel panel-info">
                                <div class="panel-heading">Admin: Add Funds to User</div>
                                <div class="panel-body">
                                    <form method="POST" action="{{ url('/wallet/admin-add-funds') }}">
                                        {{ csrf_field() }}
                                        <div class="row">
                                            <div class="col-md-4">
                                                <div class="form-group">
                                                    <label for="user_id">User</label>
                                                    <select class="form-control" id="user_id" name="user_id" required>
                                                        <option value="">Select User</option>
                                                        @foreach(App\User::where('user_type', 5)->get() as $user)
                                                            <option value="{{ $user->id }}">{{ $user->name }} ({{ $user->username }})</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label for="admin_amount">Amount (₹)</label>
                                                    <input type="number" step="0.01" min="0.01" max="999999.99" class="form-control" id="admin_amount" name="amount" required>
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label for="admin_description">Description</label>
                                                    <input type="text" class="form-control" id="admin_description" name="description" maxlength="255">
                                                </div>
                                            </div>
                                            <div class="col-md-2">
                                                <div class="form-group">
                                                    <label>&nbsp;</label>
                                                    <button type="submit" class="btn btn-info form-control">Add Funds</button>
                                                </div>
                                            </div>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                    @endif

                    <div class="panel panel-default">
                        <div class="panel-heading">Recent Transactions</div>
                        <div class="panel-body">
                            @if($recentTransactions->count() > 0)
                                <div class="table-responsive">
                                    <table class="table table-striped">
                                        <thead>
                                            <tr>
                                                <th>Date</th>
                                                <th>Type</th>
                                                <th>Amount</th>
                                                <th>Description</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($recentTransactions as $transaction)
                                            <tr>
                                                <td>{{ $transaction->created_at->format('d/m/Y H:i') }}</td>
                                                <td>
                                                    <span class="label label-{{ $transaction->type == 'credit' ? 'success' : 'warning' }}">
                                                        {{ ucfirst($transaction->type) }}
                                                    </span>
                                                </td>
                                                <td class="text-{{ $transaction->type == 'credit' ? 'success' : 'danger' }}">
                                                    {{ $transaction->type == 'credit' ? '+' : '-' }}₹{{ number_format($transaction->amount, 2) }}
                                                </td>
                                                <td>{{ $transaction->description }}</td>
                                            </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                                <div class="text-center">
                                    <a href="{{ url('/wallet/transactions') }}" class="btn btn-default">View All Transactions</a>
                                </div>
                            @else
                                <p class="text-muted">No transactions yet.</p>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
