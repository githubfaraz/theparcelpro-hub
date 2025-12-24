<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

class Wallet extends Model
{
    protected $fillable = ['user_id', 'balance'];

    protected $casts = [
        'balance' => 'decimal:2'
    ];

    public function user()
    {
        return $this->belongsTo('App\User');
    }

    public function transactions()
    {
        return $this->hasMany('App\WalletTransaction')->orderBy('created_at', 'desc');
    }

    public function addFunds($amount, $description = 'Funds added', $reference_id = null)
    {
        if ($amount <= 0) {
            return false;
        }

        $this->increment('balance', $amount);
        
        $this->transactions()->create([
            'type' => 'credit',
            'amount' => $amount,
            'description' => $description,
            'reference_id' => $reference_id
        ]);

        return true;
    }

    public function deductFunds($amount, $description = 'Funds deducted', $reference_id = null)
    {
        if ($amount <= 0 || $this->balance < $amount) {
            return false;
        }

        $this->decrement('balance', $amount);
        
        $this->transactions()->create([
            'type' => 'debit',
            'amount' => $amount,
            'description' => $description,
            'reference_id' => $reference_id
        ]);

        return true;
    }

    public function hasBalance($amount)
    {
        return $this->balance >= $amount;
    }
}
