<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Fixtures that need PHP 7.0 syntax (return types); loaded only on PHP >= 7.0.
 */
class SecTypedUser extends Model
{

    use \Kyslik\ColumnSortable\Sortable;

    protected $table = 'sec_users';

    public $sortable = ['name'];


    public function typedDetail(): HasOne
    {
        $relation = $this->hasOne(SecProfile::class, 'sec_user_id');

        return $relation;
    }


    public function label(): string
    {
        SecUser::$sideEffects[] = 'label';

        return 'label';
    }
}
