<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['note_id', 'project_id', 'target_key'])]
class LogbookLink extends Model
{
    public $timestamps = false;
}
