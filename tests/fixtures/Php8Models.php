<?php

namespace Kyslik\ColumnSortable\Tests\SortableRelationSecurity;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Fixtures that need PHP 8 syntax; loaded only on PHP >= 8.0.
 */
class UserE extends Model
{

    use \Kyslik\ColumnSortable\Sortable;

    protected $table = 'sec_users';

    public $sortable = ['name'];


    public function unionTyped(): HasOne|BelongsTo
    {
        $relation = $this->hasOne(Profile::class, 'sec_user_id');

        return $relation;
    }
}
