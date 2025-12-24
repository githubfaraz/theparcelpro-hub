<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

class WalletTransaction extends Model
{
    protected $fillable = ['wallet_id', 'type', 'amount', 'description', 'reference_id'];

    protected $casts = [
        'amount' => 'decimal:2'
    ];

    public function wallet()
    {
        return $this->belongsTo('App\Wallet');
    }

    public function scopeCredits($query)
    {
        return $query->where('type', 'credit');
    }

    public function scopeDebits($query)
    {
        return $query->where('type', 'debit');
    }
}
