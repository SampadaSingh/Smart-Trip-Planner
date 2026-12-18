<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TripExpenseMember extends Model
{
    protected $fillable = ['trip_id', 'user_id', 'name', 'email', 'status'];
}
