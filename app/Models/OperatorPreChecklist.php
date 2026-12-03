<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OperatorPreChecklist extends Model
{
    protected $fillable = [
        'operator_name',
        'economic_number',
        'transport_line',
        'client_id',
        'client_name',
        'tractor_plate',
        'tractor_plate_photo',
        'trailer_plate_1',
        'trailer_plate_1_photo',
        'is_full',
        'trailer_plate_2',
        'trailer_plate_2_photo',
        'inspection_date',
        'inspection_time',
        'created_by',
    ];

    protected $casts = [
        'is_full' => 'boolean',
        'inspection_date' => 'date:Y-m-d',
    ];

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
