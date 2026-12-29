<?php

namespace Kyslik\ColumnSortable;

use BadMethodCallException;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Schema;
use Kyslik\ColumnSortable\Exceptions\ColumnSortableException;

/**
 * Sortable trait.
 */
trait Sortable
{

    /**
     * @param Builder $query
     * @param array|string|null $defaultParameters
     *
     * @return Builder
     * @throws ColumnSortableException
     */
    public function scopeSortable(Builder $query, $defaultParameters = null): Builder
    {
        // SortableLink::sortedDirection() repeats these rules to show the sort on the link: change both together.
        if (request()->allFilled(['sort', 'direction'])) { // allFilled() is macro
            $requestParameters = request()->only(['sort', 'direction']);

            // An array (?sort[]=name, ?direction[]=asc) next to a non-empty sort is treated as if the parameters were
            // missing. An empty sort leaves the query unsorted, unless default_for_unknown_column is set and
            // there is a default to sort by.
            if (empty($requestParameters['sort'])
                || ( ! is_array($requestParameters['sort']) && ! is_array($requestParameters['direction']))) {
                if ( ! config('columnsortable.default_for_unknown_column', false)) {
                    return $this->queryOrderBuilder($query, $requestParameters);
                }

                return $this->queryOrderBuilderOrDefault($query, $requestParameters, $defaultParameters);
            }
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
     * Orders by the request or, when the model can't sort by its column, by the default as if the request had no sort.
     * When neither can be sorted by, the query is left as the request made it (a relation column's join included).
     *
     * Which one to use is decided before the query is touched, and the query object is never swapped for another:
     * Eloquent puts the wheres a scope adds in parentheses on the object it had before the scope ran.
     *
     * @param Builder $query
     * @param array $requestParameters
     * @param array|string|null $defaultParameters
     *
     * @return Builder
     * @throws ColumnSortableException
     */
    private function queryOrderBuilderOrDefault(Builder $query, array $requestParameters, $defaultParameters): Builder
    {
        $requestSortType = $this->requestedSortType($query, $requestParameters);
        if ($requestSortType !== 'none') {
            return $this->queryOrderBuilder($query, $requestParameters, $requestSortType);
        }

        // Run on a copy only to throw for a relation that can't be sorted by.
        $this->queryOrderBuilder(clone $query, $requestParameters, 'none');

        $defaultSortArray = $this->formatToParameters($defaultParameters ?? $this->getDefaultSortable());
        $defaultSortType  = $this->requestedSortType($query, $defaultSortArray);
        if ($defaultSortType === 'none') {
            $this->queryOrderBuilder(clone $query, $defaultSortArray, 'none');

            return $this->queryOrderBuilder($query, $requestParameters, 'none');
        }

        if (config('columnsortable.allow_request_modification', true)) {
            request()->merge($defaultSortArray);
        }

        return $this->queryOrderBuilder($query, $defaultSortArray, $defaultSortType);
    }


    /**
     * What queryOrderBuilder() would sort by, found without changing the query: see sortType().
     *
     * @param Builder $query
     * @param array $sortParameters
     *
     * @return string
     */
    private function requestedSortType(Builder $query, array $sortParameters): string
    {
        list($column) = $this->parseParameters($sortParameters);
        if (is_null($column)) {
            return 'none';
        }

        $model         = $this;
        $explodeResult = SortableLink::explodeSortParameter($column);
        if ( ! empty($explodeResult)) {
            try {
                // Must run before getRelation(): Eloquent resolves a relation by calling the method of that name.
                $this->assertSortableRelation($explodeResult[0]);
                $model = $query->getRelation($explodeResult[0])->getRelated();
            } catch (\Exception $e) {
                // queryOrderBuilder() throws the exception for it.
                return 'none';
            }

            $column = $explodeResult[1];
        }

        return $this->sortType($model, $column);
    }


    /**
     * How the model sorts by the column: 'hook', 'alias' ($sortableAs), 'column' or, when it can't, 'none'.
     * Only a model without $sortable needs the database for this, to look for the column in the table.
     *
     * @param \Illuminate\Database\Eloquent\Model $model
     * @param string $column
     *
     * @return string
     */
    private function sortType($model, $column): string
    {
        if ( ! is_null($this->sortableHookName($model, $column))) {
            return 'hook';
        }

        if (isset($model->sortableAs) && in_array($column, $model->sortableAs)) {
            return 'alias';
        }

        return $this->columnExists($model, $column) ? 'column' : 'none';
    }


    /**
     * Returns the first element of defined sortable columns from the Model
     *
     * @return array|null
     */
    private function getDefaultSortable(): ?array
    {
        if (config('columnsortable.default_first_column', false)) {
            $sortBy = Arr::first($this->sortable);
            if ( ! is_null($sortBy)) {
                return [$sortBy => config('columnsortable.default_direction', 'asc')];
            }
        }

        return null;
    }


    /**
     * @param Builder $query
     * @param array                              $sortParameters
     * @param string|null $sortType the column's sortType(), when it is already known
     *
     * @return Builder
     *
     * @throws ColumnSortableException
     */
    private function queryOrderBuilder(Builder $query, array $sortParameters, ?string $sortType = null): Builder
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
                $query    = $this->queryJoinBuilder($query, $relation, $relationName);
            } catch (BadMethodCallException $e) {
                throw new ColumnSortableException($relationName, 1, $e);
            } catch (\Exception $e) {
                throw new ColumnSortableException($relationName, 2, $e);
            }

            $model      = $relation->getRelated();
            $orderTable = $this->joinedTableName($relation);
        }

        $sortType = $sortType ?? $this->sortType($model, $column);
        if ($sortType === 'hook') {
            return call_user_func_array([$model, $this->sortableHookName($model, $column)], [$query, $direction]);
        }

        if ($sortType === 'alias') {
            $query = $query->orderBy($column, $direction);
        } elseif ($sortType === 'column') {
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
    private function parseParameters(array $parameters): array
    {
        $column = Arr::get($parameters, 'sort');
        if (empty($column)) {
            return [null, null];
        }

        // The direction reaches the hooks as given, so it is not lowercased here as it is in SortableLink.
        $direction = Arr::get($parameters, 'direction');
        if (is_null($direction) || is_array($direction) || ! in_array(strtolower($direction), ['asc', 'desc'])) {
            $direction = config('columnsortable.default_direction', 'asc');
        }

        // A JSON body can hold true, which in_array() finds equal to any column name. As a string it is "1", like ?sort=1.
        return [(string) $column, $direction];
    }


    /**
     * @param Builder $query
     * @param BelongsTo|HasOne|MorphOne $relation
     * @param string $relationName the relation's method name, for a list in $sortableWithTrashed
     *
     * @return Builder
     *
     * @throws \Exception
     */
    private function queryJoinBuilder(Builder $query, $relation, string $relationName = ''): Builder
    {
        $relatedTable = $relation->getRelated()->getTable();
        $parentTable  = $relation->getParent()->getTable();
        $morphType    = null;

        if ($relation instanceof MorphTo) {
            // A MorphTo extends BelongsTo, but its related table depends on each row's type: there is no one table to join.
            throw new \Exception();
        } elseif ($relation instanceof HasOne) {
            $relatedPrimaryKey = $relation->getQualifiedForeignKeyName();
            $parentPrimaryKey  = $relation->getQualifiedParentKeyName();
        } elseif ($relation instanceof MorphOne) {
            // Like HasOne, plus the type column: other models' rows can share the same id.
            $relatedPrimaryKey = $relation->getQualifiedForeignKeyName();
            $parentPrimaryKey  = $relation->getQualifiedParentKeyName();
            $morphType         = $relation->getQualifiedMorphType();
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
            $morphType         = is_null($morphType) ? null : $joinedTable.strrchr('.'.$morphType, '.');
            $relatedTable      = $relatedTable.' as '.$joinedTable;
        }

        $morphClass = is_null($morphType) ? null : $relation->getMorphClass();

        // A join type that has no subquery form (joinWhere, say) joins the plain table.
        $relatedQuery = is_null($this->subqueryJoinType()) ? null : $this->relatedRowsQuery($relation, $relationName, $parentTable);
        if ( ! is_null($relatedQuery)) {
            // Joined under the table's name (or its self-join alias), so "table.column" keeps working in the order by,
            // in hooks and in the app's own clauses.
            $relatedTable = $relatedQuery;
        }

        return $this->formJoin($query, $parentTable, $relatedTable, $parentPrimaryKey, $relatedPrimaryKey, $morphType, $morphClass, $joinedTable);
    }


    /**
     * The rows the relation itself returns, when they are not simply every row of the related table: its own
     * conditions (->where(), ->limit(), latestOfMany(), ofMany()) and the related model's global scopes, such as
     * SoftDeletes. Null when the plain table is joined: the relation has none of these, its query can't be built here,
     * or it refers to the listed table, which a joined subquery can't see.
     *
     * @param \Illuminate\Database\Eloquent\Relations\Relation $relation
     * @param string                                           $relationName
     * @param string                                           $parentTable
     *
     * @return QueryBuilder|null
     */
    private function relatedRowsQuery($relation, string $relationName, string $parentTable): ?QueryBuilder
    {
        $relatedTable = $relation->getRelated()->getTable();

        try {
            $related = $this->relationQuery($relation, $relationName, $relatedTable);
            if (is_null($related)) {
                return null;
            }

            // Runs the callbacks of latestOfMany() and ofMany(), and the scopes of their subqueries, here and not when
            // the query runs.
            $sql = $related->toSql();
        } catch (\Throwable $e) {
            // A condition or scope that can't run here, such as one that needs a logged-in user.
            return null;
        }

        $prefix = $related->getGrammar()->getTablePrefix();
        if ($parentTable !== $relatedTable && $this->refersToTable($sql, $parentTable, $prefix)) {
            return null;
        }

        return $related;
    }


    /**
     * Whether the SQL names a column of the table, quoted or not ("users"."name", users.name), with or without the
     * connection's table prefix. A table whose name only ends with this one's is another table.
     *
     * @param string $sql
     * @param string $table
     * @param string $prefix the connection's table prefix
     *
     * @return bool
     */
    private function refersToTable(string $sql, string $table, string $prefix): bool
    {
        $names = array_map(function ($name) {
            return preg_quote($name, '/');
        }, array_unique([$table, $prefix.$table]));

        return preg_match('/(?<![\w.$])["`\[]?(?:'.implode('|', $names).')["`\]]?\s*\./i', $sql) === 1;
    }


    /**
     * The relation's own query, with every column of the related table, or null when it has no conditions, limit or
     * scopes.
     *
     * @param \Illuminate\Database\Eloquent\Relations\Relation $relation
     * @param string                                           $relationName
     * @param string                                           $relatedTable
     *
     * @return QueryBuilder|null
     */
    private function relationQuery($relation, string $relationName, string $relatedTable): ?QueryBuilder
    {
        $related = clone $relation->getQuery();
        if ($this->joinsTrashed($relationName)) {
            $related->withoutGlobalScope(SoftDeletingScope::class);
        }

        // latestOfMany() and ofMany() add their join in a callback that runs just before the query does. A relation's
        // ->limit() becomes a limit per parent (groupLimit) when the relation is used for many parents.
        $related = $related->toBase();
        $limited = ! is_null($related->limit) || ! empty($related->groupLimit);
        if ( ! $limited && empty($related->wheres) && empty($related->joins) && empty($related->groups)
            && empty($related->havings) && empty($related->unions) && empty($related->beforeQueryCallbacks)) {
            return null;
        }

        // The order only matters when it picks the rows a limit keeps. reorder() also drops the order's bindings.
        if ( ! $limited) {
            $related->reorder();
        }

        // Every column of the table, as a plain join has, whatever the relation selects: the join key and the sorted
        // column must be there, and a join inside the relation must not add columns of the same name.
        return $related->select($relatedTable.'.*');
    }


    /**
     * Whether soft-deleted related rows are joined for this relation: the model's $sortableWithTrashed (true, false, a
     * relation name or a list of them) unless it is null, otherwise the with_trashed_relations config. A relation
     * defined with ->withTrashed(), ->withoutTrashed() or ->onlyTrashed() keeps that.
     *
     * @param string $relationName
     *
     * @return bool
     */
    private function joinsTrashed(string $relationName): bool
    {
        if (isset($this->sortableWithTrashed)) {
            $setting = is_string($this->sortableWithTrashed) ? [$this->sortableWithTrashed] : $this->sortableWithTrashed;
            if ( ! is_array($setting)) {
                return (bool) $setting;
            }

            // Method names are case-insensitive, so ?sort=LOGIN.ip uses the login relation.
            return in_array(strtolower($relationName), array_map('strtolower', $setting), true);
        }

        return (bool) config('columnsortable.with_trashed_relations', false);
    }


    /**
     * The name the related table has in the join: its own name, or an alias when the relation points to the
     * model's own table.
     *
     * @param \Illuminate\Database\Eloquent\Relations\Relation $relation
     *
     * @return string
     */
    private function joinedTableName($relation): string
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
    private function columnExists($model, $column): bool
    {
        return (isset($model->sortable)) ? in_array($column, $model->sortable) :
            Schema::connection($model->getConnectionName())->hasColumn($model->getTable(), $column);
    }


    /**
     * @param array|string $array
     *
     * @return array
     */
    private function formatToParameters($array): array
    {
        if (empty($array)) {
            return [];
        }

        $defaultDirection = config('columnsortable.default_direction', 'asc');

        if (is_string($array)) {
            return ['sort' => $array, 'direction' => $defaultDirection];
        }

        if (key($array) === 0) {
            return ['sort' => $array[0], 'direction' => $defaultDirection];
        }

        // The query sorts a null or empty direction in default_direction, and the request gets that direction too, so
        // the link shows the sort. An array is copied as given.
        $direction = reset($array);
        if (is_null($direction) || (is_string($direction) && trim($direction) === '')) {
            $direction = $defaultDirection;
        }

        return ['sort' => key($array), 'direction' => $direction];
    }


    /**
     * The joinSub() type of the configured join_type, or null when it has none.
     *
     * @return string|null
     */
    private function subqueryJoinType(): ?string
    {
        $types = ['join' => 'inner', 'leftJoin' => 'left', 'rightJoin' => 'right', 'crossJoin' => 'cross'];

        return $types[config('columnsortable.join_type', 'leftJoin')] ?? null;
    }


    /**
     * @param $query
     * @param $parentTable
     * @param string|QueryBuilder $relatedTable the table, or the relation's rows to join as a subquery
     * @param $parentPrimaryKey
     * @param $relatedPrimaryKey
     * @param string|null $morphType  qualified type column of a MorphOne relation
     * @param string|null $morphClass the parent's morph class the type column must match
     * @param string|null $joinedAs   the name a subquery in $relatedTable is joined under
     *
     * @return mixed
     */
    private function formJoin($query, $parentTable, $relatedTable, $parentPrimaryKey, $relatedPrimaryKey, $morphType = null, $morphClass = null, $joinedAs = null)
    {
        $joinType = config('columnsortable.join_type', 'leftJoin');

        if ($query->getQuery()->columns === null) {
            $query->select($parentTable.'.*');
        }

        $on = $parentPrimaryKey;
        if ( ! is_null($morphType)) {
            $on = function ($join) use ($parentPrimaryKey, $relatedPrimaryKey, $morphType, $morphClass) {
                $join->on($parentPrimaryKey, '=', $relatedPrimaryKey)->where($morphType, '=', $morphClass);
            };
        }

        if ($relatedTable instanceof QueryBuilder) {
            return $query->joinSub($relatedTable, $joinedAs, $on, '=', $relatedPrimaryKey, $this->subqueryJoinType());
        }

        return $query->{$joinType}($relatedTable, $on, '=', $relatedPrimaryKey);
    }


    /**
     * Decide whether a relation name taken from the request may be passed to getRelation().
     * The method is never called to find out; only its declaration (and, as a last resort, its source) is inspected.
     *
     * @param string $name
     *
     * @return void
     *
     * @throws ColumnSortableException
     */
    private function assertSortableRelation($name): void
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
    private function sortableHookName($model, string $column): ?string
    {
        $hook = Str::camel($column).'Sortable';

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
    private function isRelationMethod(string $name): bool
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

        // A declared type is trusted either way.
        if ($method->hasReturnType()) {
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
    private function isDeclaredByIlluminate(\ReflectionMethod $method): bool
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
    private function collectTraits(\ReflectionClass $class): array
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
    private function reflectionTypeIsRelation(\ReflectionType $type): bool
    {
        if ($type instanceof \ReflectionNamedType) {
            $types = [$type];
        } elseif ($type instanceof \ReflectionUnionType) {
            $types = $type->getTypes();
        } else {
            return false; // intersection types and anything unknown
        }

        $names = [];
        foreach ($types as $namedType) {
            if ( ! $namedType instanceof \ReflectionNamedType) {
                return false;
            }
            $names[] = $namedType->getName();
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
    private function docblockReturnType(\ReflectionMethod $method): ?string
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
    private function docblockTypeIsRelation(string $type): bool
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
    private function typeNamesAreRelations(array $names, bool $fromDocblock): bool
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
    private function bodyStartsWithRelationBuilder(\ReflectionMethod $method): bool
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
    private function nextCodeToken(array $tokens, int $index): ?int
    {
        for ($count = count($tokens); $index < $count; $index++) {
            if ( ! is_array($tokens[$index]) || ! in_array($tokens[$index][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                return $index;
            }
        }

        return null;
    }
}
