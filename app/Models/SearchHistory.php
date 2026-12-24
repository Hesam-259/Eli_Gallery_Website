<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SearchHistory extends Model
{
    public $timestamps = false;

    protected $table = 'search_history';

    protected $fillable = ['session_key', 'user_id', 'term', 'created_at'];
}
