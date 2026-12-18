<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ExpenseRecord extends Model
{
    use SoftDeletes;

    protected $fillable = ['trip_id', 'user_id', 'expense_date', 'category', 'description', 'amount', 'currency',
        'paid_by_member_id', 'split_details', 'request_key', 'revision'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'expense_date' => 'date', 'split_details' => 'array', 'revision' => 'integer'];
    }
}
