<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CourseResource extends Model
{
    protected $fillable = ['title', 'description', 'section_id', 'lesson_id', 'url'];
    protected $hidden = ['storage_key'];
}
