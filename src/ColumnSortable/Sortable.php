<?php

namespace Kyslik\ColumnSortable;

use BadMethodCallException;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Schema;
use Kyslik\ColumnSortable\Exceptions\ColumnSortableException;

/**
 * Sortable trait.
 */
trait Sortable
{

    /**
     * @param \Illuminate\Database\Query\Builder $query
     * @param array|null                         $defaultParameters
     *
     * @return \Illuminate\Database\Query\Builder
     * @throws \Kyslik\ColumnSortable\Exceptions\ColumnSortableException
     */
    public function scopeSortable($query, $defaultParameters = null)
    {
        if (request()->allFilled(['sort', 'direction'])) { // allFilled() is macro
            return $this->queryOrderBuilder($query, request()->only(['sort', 'direction']));
        }

        if (is_null($defaultParameters)) {
            $defaultParameters = $this->getDefaultSortable();
        }

        if ( ! is_null($defaultParameters)) {
            $defaultSortArray = $this->formatToParameters($defaultParameters);
            if (config('columnsortable.allow_request_modification', true) && ! empty($defaultSortArray)) {
                request()->merge($defaultSortArray);
            }

            return $this->queryOrderBuilder($query, $defaultSortArray);
        }

        return $query;
    }


    /**
     * Returns the first element of defined sortable columns from the Model
     *
     * @return array|null
     */
    private function getDefaultSortable()
    {
        if (config('columnsortable.default_first_column', false)) {
            $sortBy = array_first($this->sortable);
            if ( ! is_null($sortBy)) {
                return [$sortBy => config('columnsortable.default_direction', 'asc')];
            }
        }

        return null;
    }


    /**
     * @param \Illuminate\Database\Query\Builder $query
     * @param array                              $sortParameters
     *
     * @return \Illuminate\Database\Query\Builder
     *
     * @throws ColumnSortableException
     */
    private function queryOrderBuilder($query, array $sortParameters)
    {
        $model      = $this;
        $orderTable = $this->getTable();

        list($column, $direction) = $this->parseParameters($sortParameters);

        if (is_null($column)) {
            return $query;
        }

        $explodeResult = SortableLink::explodeSortParameter($column);
        if ( ! empty($explodeResult)) {
            $relationName = $explodeResult[0];
            $column       = $explodeResult[1];

            // Must run before getRelation(): Eloquent resolves a relation by calling the method of that name.
            $this->assertSortableRelation($relationName);

            try {
                $relation = $query->getRelation($relationName);
                $query    = $this->queryJoinBuilder($query, $relation);
            } catch (BadMethodCallException $e) {
                throw new ColumnSortableException($relationName, 1, $e);
            } catch (\Exception $e) {
                throw new ColumnSortableException($relationName, 2, $e);
            }

            $model      = $relation->getRelated();
            $orderTable = $this->joinedTableName($relation);
        }

        $sortableHook = $this->sortableHookName($model, $column);
        if ( ! is_null($sortableHook)) {
            return call_user_func_array([$model, $sortableHook], [$query, $direction]);
        }

        if (isset($model->sortableAs) && in_array($column, $model->sortableAs)) {
            $query = $query->orderBy($column, $direction);
        } elseif ($this->columnExists($model, $column)) {
            $column = $orderTable.'.'.$column;
            $query  = $query->orderBy($column, $direction);
        }

        return $query;
    }


    /**
     * @param array $parameters
     *
     * @return array
     */
    private function parseParameters(array $parameters)
    {
        $column = array_get($parameters, 'sort');
        if (empty($column)) {
            return [null, null];
        }

        $direction = array_get($parameters, 'direction', []);
        if ( ! in_array(strtolower($direction), ['asc', 'desc'])) {
            $direction = config('columnsortable.default_direction', 'asc');
        }

        return [$column, $direction];
    }


    /**
     * @param \Illuminate\Database\Query\Builder $query
     * @param \Illuminate\Database\Eloquent\Relations\BelongsTo|\Illuminate\Database\Eloquent\Relations\HasOne $relation
     *
     * @return \Illuminate\Database\Query\Builder
     *
     * @throws \Exception
     */
    private function queryJoinBuilder($query, $relation)
    {
        $relatedTable = $relation->getRelated()->getTable();
        $parentTable  = $relation->getParent()->getTable();

        if ($relation instanceof HasOne) {
            $relatedPrimaryKey = $relation->getQualifiedForeignKeyName();
            $parentPrimaryKey  = $relation->getQualifiedParentKeyName();
        } elseif ($relation instanceof BelongsTo) {
            $relatedPrimaryKey = $relation->getQualifiedOwnerKeyName();
            $parentPrimaryKey  = $relation->getQualifiedForeignKeyName();
        } else {
            throw new \Exception();
        }

        $joinedTable = $this->joinedTableName($relation);
        if ($joinedTable !== $relatedTable) {
            // Self-join: alias the joined copy, never the base table. Where clauses and global scopes written as
            // "table.column" (tenant or owner filters, SoftDeletes) must keep filtering the listed rows.
            $relatedPrimaryKey = $joinedTable.strrchr('.'.$relatedPrimaryKey, '.');
            $relatedTable      = $relatedTable.' as '.$joinedTable;
        }

        return $this->formJoin($query, $parentTable, $relatedTable, $parentPrimaryKey, $relatedPrimaryKey);
    }


    /**
     * The name the related table has in the join: its own name, or an alias when the relation points to the
     * model's own table.
     *
     * @param \Illuminate\Database\Eloquent\Relations\Relation $relation
     *
     * @return string
     */
    private function joinedTableName($relation)
    {
        $relatedTable = $relation->getRelated()->getTable();

        return $relatedTable === $relation->getParent()->getTable() ? 'sortable_'.$relatedTable : $relatedTable;
    }


    /**
     * @param $model
     * @param $column
     *
     * @return bool
     */
    private function columnExists($model, $column)
    {
        return (isset($model->sortable)) ? in_array($column, $model->sortable) :
            Schema::connection($model->getConnectionName())->hasColumn($model->getTable(), $column);
    }


    /**
     * @param array|string $array
     *
     * @return array
     */
    private function formatToParameters($array)
    {
        if (empty($array)) {
            return [];
        }

        $defaultDirection = config('columnsortable.default_direction', 'asc');

        if (is_string($array)) {
            return ['sort' => $array, 'direction' => $defaultDirection];
        }

        return (key($array) === 0) ? ['sort' => $array[0], 'direction' => $defaultDirection] : [
            'sort'      => key($array),
            'direction' => reset($array),
        ];
    }


    /**
     * @param $query
     * @param $parentTable
     * @param $relatedTable
     * @param $parentPrimaryKey
     * @param $relatedPrimaryKey
     *
     * @return mixed
     */
    private function formJoin($query, $parentTable, $relatedTable, $parentPrimaryKey, $relatedPrimaryKey)
    {
        $joinType = config('columnsortable.join_type', 'leftJoin');

        return $query->select($parentTable.'.*')->{$joinType}($relatedTable, $parentPrimaryKey, '=', $relatedPrimaryKey);
    }


    /**
     * Decide whether a relation name taken from the request may be passed to getRelation().
     * The method is never called to find out; only its declaration (and, as a last resort, its source) is inspected.
     *
     * @param string $name
     *
     * @throws \Kyslik\ColumnSortable\Exceptions\ColumnSortableException
     */
    private function assertSortableRelation($name)
    {
        if ( ! is_string($name) || ! preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
            throw new ColumnSortableException((string) $name, 1);
        }

        // An explicit allowlist on the model replaces every other rule.
        if (property_exists($this, 'sortableRelations')) {
            if (in_array($name, (array) $this->sortableRelations, true)) {
                return;
            }

            throw new ColumnSortableException($name, 1);
        }

        if ( ! $this->isRelationMethod($name)) {
            throw new ColumnSortableException($name, 1);
        }
    }


    /**
     * The model's {column}Sortable hook for this column, or null when there is none that may be called.
     *
     * @param \Illuminate\Database\Eloquent\Model $model
     * @param string                              $column
     *
     * @return string|null
     */
    private function sortableHookName($model, $column)
    {
        $hook = camel_case($column).'Sortable';

        // PHP method names are case-insensitive: ?sort=scope or ?sort=SCOPE would re-enter scopeSortable() forever.
        if (strcasecmp($hook, 'scopeSortable') === 0 || ! method_exists($model, $hook)) {
            return null;
        }

        $method = new \ReflectionMethod($model, $hook);

        // Only public methods are hooks, and never one of this trait's own methods, not even under an alias:
        // with use Sortable { scopeSortable as traitScopeSortable; }, ?sort=traitScope would recurse forever.
        if ( ! $method->isPublic() || $method->getFileName() === __FILE__) {
            return null;
        }

        return $hook;
    }


    /**
     * @param string $name
     *
     * @return bool
     */
    private function isRelationMethod($name)
    {
        static $cache = [];

        // method_exists() rules out everything reached through __call(): Builder methods such as truncate().
        // It runs before the cache, so names from the request that are not methods are never stored.
        if ( ! method_exists($this, $name)) {
            return false;
        }

        $key = get_class($this).'::'.strtolower($name);
        if (array_key_exists($key, $cache)) {
            return $cache[$key];
        }

        $method = new \ReflectionMethod($this, $name);

        if ( ! $method->isPublic() || $method->isStatic() || $method->getNumberOfRequiredParameters() > 0
            || $this->isDeclaredByIlluminate($method)) {
            return $cache[$key] = false;
        }

        // A declared type is trusted either way (return types exist from PHP 7.0).
        if (method_exists($method, 'hasReturnType') && $method->hasReturnType()) {
            return $cache[$key] = $this->reflectionTypeIsRelation($method->getReturnType());
        }

        $docType = $this->docblockReturnType($method);
        if ( ! is_null($docType)) {
            return $cache[$key] = $this->docblockTypeIsRelation($docType);
        }

        return $cache[$key] = $this->bodyStartsWithRelationBuilder($method);
    }


    /**
     * True when the method comes from an Illuminate\ class, or from an Illuminate\ trait used anywhere in the hierarchy.
     *
     * @param \ReflectionMethod $method
     *
     * @return bool
     */
    private function isDeclaredByIlluminate(\ReflectionMethod $method)
    {
        $declaringClass = $method->getDeclaringClass();
        if (strpos($declaringClass->getName(), 'Illuminate\\') === 0) {
            return true;
        }

        // getDeclaringClass() reports the using class for trait methods, so match the method's file against the traits.
        $file = $method->getFileName();
        for ($class = $declaringClass; $class; $class = $class->getParentClass()) {
            foreach ($this->collectTraits($class) as $trait) {
                if ($trait->getFileName() === $file) {
                    return strpos($trait->getName(), 'Illuminate\\') === 0;
                }
            }
        }

        return false;
    }


    /**
     * @param \ReflectionClass $class
     *
     * @return \ReflectionClass[]
     */
    private function collectTraits(\ReflectionClass $class)
    {
        $traits = [];
        foreach ($class->getTraits() as $trait) {
            $traits[] = $trait;
            $traits   = array_merge($traits, $this->collectTraits($trait));
        }

        return $traits;
    }


    /**
     * @param \ReflectionType $type
     *
     * @return bool
     */
    private function reflectionTypeIsRelation($type)
    {
        $types = ($type instanceof \ReflectionUnionType) ? $type->getTypes() : [$type];

        $names = [];
        foreach ($types as $singleType) {
            // ReflectionNamedType::getName() exists from PHP 7.1; PHP 7.0 only has __toString().
            $names[] = ($singleType instanceof \ReflectionNamedType) ? $singleType->getName() : (string) $singleType;
        }

        return $this->typeNamesAreRelations($names, false);
    }


    /**
     * The type part of the first @return tag, with generics removed; null when there is no @return tag.
     *
     * @param \ReflectionMethod $method
     *
     * @return string|null
     */
    private function docblockReturnType(\ReflectionMethod $method)
    {
        $doc = $method->getDocComment();
        if ($doc === false || ! preg_match('/@return\s+([^\r\n*]*)/', $doc, $matches)) {
            return null;
        }

        $type = $matches[1];
        do {
            $type = preg_replace('/<[^<>]*>|\{[^{}]*\}/', '', $type, -1, $count);
        } while ($count > 0);

        $type = preg_split('/\s+/', trim($type));

        return str_replace(['(', ')'], '', $type[0]);
    }


    /**
     * @param string $type
     *
     * @return bool
     */
    private function docblockTypeIsRelation($type)
    {
        if ($type === '' || strpos($type, '&') !== false) {
            return false;
        }

        return $this->typeNamesAreRelations(explode('|', $type), true);
    }


    /**
     * Every non-null type must be an Eloquent Relation, and there must be at least one.
     * Docblock short names (HasOne) resolve only against Illuminate\Database\Eloquent\Relations.
     *
     * @param string[] $names
     * @param bool     $fromDocblock
     *
     * @return bool
     */
    private function typeNamesAreRelations(array $names, $fromDocblock)
    {
        $relations = 0;
        foreach ($names as $name) {
            $name = ltrim($name, '?');
            if (strtolower($name) === 'null') {
                continue;
            }

            if ($fromDocblock) {
                $name = strpos($name, '\\') === false ? 'Illuminate\\Database\\Eloquent\\Relations\\'.$name : ltrim($name, '\\');
            }

            if ( ! preg_match('/^[A-Za-z_][A-Za-z0-9_\\\\]*$/', $name) || ! class_exists($name)
                || ! is_a($name, Relation::class, true)) {
                return false;
            }
            $relations++;
        }

        return $relations > 0;
    }


    /**
     * Last resort for relations declared without a return type or @return tag (the style shown in older READMEs):
     * read the method's source and accept it only if its first statement is `return $this-><relation builder>(`.
     * Nothing is executed.
     *
     * @param \ReflectionMethod $method
     *
     * @return bool
     */
    private function bodyStartsWithRelationBuilder(\ReflectionMethod $method)
    {
        $builders = [
            'hasone', 'hasonethrough', 'hasmany', 'hasmanythrough', 'belongsto', 'belongstomany',
            'morphone', 'morphmany', 'morphto', 'morphtomany', 'morphedbymany',
        ];

        $file = $method->getFileName();
        if ($file === false || ! is_file($file) || ! is_readable($file)) {
            return false;
        }

        $lines = file($file);
        if ($lines === false) {
            return false;
        }

        $source = implode('', array_slice($lines, $method->getStartLine() - 1,
            $method->getEndLine() - $method->getStartLine() + 1));
        $tokens = token_get_all('<?php '.$source);
        $count  = count($tokens);

        // Find "function <name>", then the "{" that opens its body.
        for ($i = 0; $i < $count; $i++) {
            if (is_array($tokens[$i]) && $tokens[$i][0] === T_FUNCTION) {
                $next = $this->nextCodeToken($tokens, $i + 1);
                if ( ! is_null($next) && is_array($tokens[$next]) && strcasecmp($tokens[$next][1], $method->getName()) === 0) {
                    break;
                }
            }
        }
        for (; $i < $count && $tokens[$i] !== '{'; $i++) {
            if ($tokens[$i] === ';') {
                return false;
            }
        }
        if ($i >= $count) {
            return false;
        }

        // The first statement must be exactly: return $this -> <builder> (
        $expected = [
            function ($token) {
                return is_array($token) && $token[0] === T_RETURN;
            },
            function ($token) {
                return is_array($token) && $token[0] === T_VARIABLE && $token[1] === '$this';
            },
            function ($token) {
                return is_array($token) && $token[0] === T_OBJECT_OPERATOR;
            },
            function ($token) use ($builders) {
                return is_array($token) && $token[0] === T_STRING && in_array(strtolower($token[1]), $builders, true);
            },
            function ($token) {
                return $token === '(';
            },
        ];

        $position = $i + 1;
        foreach ($expected as $matches) {
            $position = $this->nextCodeToken($tokens, $position);
            if (is_null($position) || ! $matches($tokens[$position])) {
                return false;
            }
            $position++;
        }

        return true;
    }


    /**
     * @param array $tokens
     * @param int   $index
     *
     * @return int|null index of the next token that is not whitespace or a comment
     */
    private function nextCodeToken(array $tokens, $index)
    {
        for ($count = count($tokens); $index < $count; $index++) {
            if ( ! is_array($tokens[$index]) || ! in_array($tokens[$index][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                return $index;
            }
        }

        return null;
    }
}
