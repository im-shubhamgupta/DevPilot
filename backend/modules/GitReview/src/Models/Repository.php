<?php

declare(strict_types=1);

namespace Modules\GitReview\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A Git repository registered for review, stored by its path relative to the repos root.
 *
 * @property int $id
 * @property string $name
 * @property string $path
 * @property string|null $default_base_branch
 * @property int|null $created_by
 */
class Repository extends Model
{
    protected $table = 'gr_repositories';

    protected $fillable = ['name', 'path', 'default_base_branch', 'created_by'];
}
