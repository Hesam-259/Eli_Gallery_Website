<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Page extends Model
{
    protected $fillable = ['slug', 'title', 'body', 'meta_title', 'meta_description', 'is_active', 'show_in_footer', 'sort_order'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'show_in_footer' => 'boolean'];
    }
}
