<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Fixtures that need PHP 7.1 syntax (nullable types); loaded only on PHP >= 7.1.
 */
class SecNullableTypedUser extends Model
{

    use \Kyslik\ColumnSortable\Sortable;

    protected $table = 'sec_users';

    public $sortable = ['name'];


    public function nullableTypedDetail(): ?HasOne
    {
        $relation = $this->hasOne(SecProfile::class, 'sec_user_id');

        return $relation;
    }
}
