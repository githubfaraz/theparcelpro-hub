<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\User;
use App\Wallet;
use App\WalletTransaction;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class WalletController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        $user = Auth::user();
        $wallet = $user->getWallet();
        $recentTransactions = $wallet->transactions()->take(10)->get();
        
        return view('wallet.index', compact('wallet', 'recentTransactions'));
    }

    public function addFunds(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'amount' => 'required|numeric|min:0.01|max:999999.99',
            'description' => 'nullable|string|max:255'
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $user = Auth::user();
        $amount = $request->amount;
        $description = $request->description ?: 'Funds added to wallet';

        if ($user->addWalletFunds($amount, $description)) {
            return back()->with('success', 'Funds added successfully! Amount: ₹' . number_format($amount, 2));
        }

        return back()->with('error', 'Failed to add funds. Please try again.');
    }

    public function deductFunds(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'amount' => 'required|numeric|min:0.01|max:999999.99',
            'description' => 'nullable|string|max:255'
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $user = Auth::user();
        $amount = $request->amount;
        $description = $request->description ?: 'Funds deducted from wallet';

        if (!$user->hasWalletBalance($amount)) {
            return back()->with('error', 'Insufficient wallet balance. Current balance: ₹' . number_format($user->getWalletBalance(), 2));
        }

        if ($user->deductWalletFunds($amount, $description)) {
            return back()->with('success', 'Funds deducted successfully! Amount: ₹' . number_format($amount, 2));
        }

        return back()->with('error', 'Failed to deduct funds. Please try again.');
    }

    public function transactionHistory(Request $request)
    {
        $user = Auth::user();
        $wallet = $user->getWallet();
        
        $query = $wallet->transactions();
        
        if ($request->has('type') && in_array($request->type, ['credit', 'debit'])) {
            $query->where('type', $request->type);
        }
        
        if ($request->has('date_from') && $request->date_from) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }
        
        if ($request->has('date_to') && $request->date_to) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }
        
        $transactions = $query->paginate(20);
        
        return view('wallet.transactions', compact('transactions', 'wallet'));
    }

    public function balance()
    {
        $user = Auth::user();
        $balance = $user->getWalletBalance();
        
        return response()->json([
            'balance' => $balance,
            'formatted_balance' => '₹' . number_format($balance, 2)
        ]);
    }

    public function adminAddFunds(Request $request)
    {
        if (Auth::user()->user_type != 1 && Auth::user()->user_type != 7) {
            return back()->with('error', 'Unauthorized access.');
        }

        $validator = Validator::make($request->all(), [
            'user_id' => 'required|exists:users,id',
            'amount' => 'required|numeric|min:0.01|max:999999.99',
            'description' => 'nullable|string|max:255'
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $user = User::findOrFail($request->user_id);
        $amount = $request->amount;
        $description = $request->description ?: 'Admin added funds';

        if ($user->addWalletFunds($amount, $description, 'admin_' . Auth::id())) {
            return back()->with('success', 'Funds added successfully to ' . $user->name . '! Amount: ₹' . number_format($amount, 2));
        }

        return back()->with('error', 'Failed to add funds. Please try again.');
    }
}
