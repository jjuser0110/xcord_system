<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BankSettingMove extends Model
{
    protected $fillable = [
        'bank_setting_id',
        'from_country_id',
        'to_country_id',
        'from_bank_id',
        'to_bank_id',
        'balance',
        'transaction_count',
        'remark',
        'moved_by_id',
    ];

    public function bankSetting()
    {
        return $this->belongsTo(BankSetting::class)->withTrashed();
    }

    public function fromCountry()
    {
        return $this->belongsTo(Country::class, 'from_country_id')->withTrashed();
    }

    public function toCountry()
    {
        return $this->belongsTo(Country::class, 'to_country_id')->withTrashed();
    }

    public function movedBy()
    {
        return $this->belongsTo(User::class, 'moved_by_id');
    }
}
