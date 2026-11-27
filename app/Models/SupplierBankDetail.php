<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class SupplierBankDetail extends Model
{
    protected $table = 'supplier_bank_details';
    protected $guarded = [];

    protected $casts = [
        'is_default'  => 'boolean',
        'verified_at' => 'datetime',
    ];

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function verifiedByUser()
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function getDecryptedAccountNumberAttribute(): string
    {
        $raw = (string) ($this->attributes['account_number_encrypted'] ?? '');
        if ($raw === '') {
            return '';
        }
        try {
            return Crypt::decryptString($raw);
        } catch (\Throwable) {
            return $raw;
        }
    }

    public function getMaskedAccountNumberAttribute(): string
    {
        $plain = $this->decrypted_account_number;
        if ($plain === '') {
            return $this->account_number_last4 ? ('XXXX' . $this->account_number_last4) : '-';
        }
        $len = strlen($plain);
        if ($len <= 4) {
            return str_repeat('X', $len);
        }
        return str_repeat('X', max(4, $len - 4)) . substr($plain, -4);
    }
}
