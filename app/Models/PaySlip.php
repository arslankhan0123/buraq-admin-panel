<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaySlip extends Model
{
    protected $guarded = ['id'];

    public function periodLabel(): string
    {
        return date('F', mktime(0, 0, 0, $this->month, 1)).' '.$this->year;
    }
}
