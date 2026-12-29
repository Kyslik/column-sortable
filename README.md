# Column sorting for Laravel 11-13

[![Latest Version](https://img.shields.io/github/release/Kyslik/column-sortable.svg?style=flat-square)](https://github.com/Kyslik/column-sortable/releases)
[![Software License](https://img.shields.io/badge/license-MIT-brightgreen.svg?style=flat-square)](LICENSE.md)
[![Total Downloads](https://img.shields.io/packagist/dt/Kyslik/column-sortable.svg?style=flat-square)](https://packagist.org/packages/Kyslik/column-sortable)
[![Tests](https://github.com/Kyslik/column-sortable/actions/workflows/run-tests.yaml/badge.svg?branch=master)](https://github.com/Kyslik/column-sortable/actions/workflows/run-tests.yaml?query=branch%3Amaster)

Package for handling column sorting in Laravel 11, 12 and 13. On older Laravel versions:

- Laravel 5.8-10: Composer installs 8.0.x, the last release that allows them.
- Laravel 5.4-5.7: use the release whose major and minor version match Laravel's, for example `5.4.*` on Laravel 5.4.
- Laravel 5.1-5.3: checkout branch [L5.1-3](https://github.com/Kyslik/column-sortable/tree/L5.1-3).

<!-- START doctoc generated TOC please keep comment here to allow auto update -->
<!-- DON'T EDIT THIS SECTION, INSTEAD RE-RUN doctoc TO UPDATE -->


- [Column sorting for Laravel 11-13](#column-sorting-for-laravel-11-13)
- [Setup](#setup)
  - [Composer](#composer)
    - [Auto discovery](#auto-discovery)
    - [Manual registration](#manual-registration)
  - [Publish configuration](#publish-configuration)
- [Usage](#usage)
  - [Blade Extension](#blade-extension)
  - [Configuration in few words](#configuration-in-few-words)
  - [Font Awesome (default font classes)](#font-awesome-default-font-classes)
    - [Font Awesome 5](#font-awesome-5)
    - [Other icon sets](#other-icon-sets)
  - [Full Example](#full-example)
    - [Routes](#routes)
    - [Controller's `index()` method](#controllers-index-method)
    - [View (_pagination included_)](#view-pagination-included)
- [HasOne / BelongsTo / MorphOne Relation sorting](#hasone--belongsto--morphone-relation-sorting)
  - [Define hasOne relation](#define-hasone-relation)
  - [Define belongsTo relation](#define-belongsto-relation)
  - [Define morphOne relation](#define-morphone-relation)
  - [Define `$sortable` arrays](#define-sortable-arrays)
  - [Blade and relation sorting](#blade-and-relation-sorting)
  - [Which methods count as relations](#which-methods-count-as-relations)
  - [Relation conditions and soft deletes](#relation-conditions-and-soft-deletes)
- [ColumnSortable overriding (advanced)](#columnsortable-overriding-advanced)
- [Aliasing](#aliasing)
  - [Using `withCount()`](#using-withcount)
- [Exception to catch](#exception-to-catch)

<!-- END doctoc generated TOC please keep comment here to allow auto update -->

# Setup

## Composer

Pull this package in through Composer:

```json
{
    "require": {
        "kyslik/column-sortable": "^8.1"
    }
}
```

```sh
composer update
```

### Auto discovery

Simply install the package and let Laravel do its magic.

### Manual registration

Only needed if your app turns off package discovery for this package (`"dont-discover"` in your `composer.json`). Add the service provider to `bootstrap/providers.php`:

```php
<?php

use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    Kyslik\ColumnSortable\ColumnSortableServiceProvider::class,
];
```

Without the provider, pages that sort fail with `Method Illuminate\Http\Request::allFilled does not exist`.

## Publish configuration

Publish the package configuration file to your application.

```sh
php artisan vendor:publish --provider="Kyslik\ColumnSortable\ColumnSortableServiceProvider" --tag="config"
```

See configuration file [(`config/columnsortable.php`)](https://github.com/Kyslik/column-sortable/blob/master/src/config/columnsortable.php) yourself and make adjustments as you wish.

# Usage

Use **Sortable** trait inside your *Eloquent* model(s). Define `$sortable` array (see example code below).

> [!NOTE]
> `Schema::hasColumn()` is run only when `$sortable` is not defined - less DB hits per request.

```php
use Illuminate\Foundation\Auth\User as Authenticatable;
use Kyslik\ColumnSortable\Sortable;

class User extends Authenticatable
{
    use Sortable;
    ...

    public $sortable = ['id',
                        'name',
                        'email',
                        'created_at',
                        'updated_at'];
    ...
}
```

You're set to go.

**Sortable** trait adds Sortable scope to the models so you can use it with paginate.

## Blade Extension

There is a blade extension for you to use **@sortablelink()**

```blade
@sortablelink('column', 'Title', ['parameter' => 'smile'],  ['rel' => 'nofollow'])
```

**Column** (1st) parameter is column in database, **Title** (2nd) parameter is displayed inside anchor tags, `array()` parameter (3rd) is default (GET) query strings parameter and `array()` parameter (4th) is for additional anchor-tag attributes. You can use a custom URL as 'href' attribute in the 4th parameter, and the query string will be appended to it. If that URL already has a query string, the sort parameters are added with `&`. A `#fragment` in it stays at the end of the link, after the query string. `'href' => '#users'` keeps the current page and jumps to the `#users` anchor.

You can omit 2nd, 3rd and 4th parameter.

The 4th parameter's values, `class` and `href` are written in double quotes, and a `"` in them is escaped as `&quot;`, so they are safe to fill with user data. Anything else is written as you give it. The `href` may lead only to an http(s) URL or a relative one. With any other scheme (`javascript:`, `data:`, `mailto:`, ...) the link goes to the current page, as without an `href`; the same applies to `@sortableurl`. An attribute name that would break the tag (one with a space, a quote, `<`, `>`, `/`, `=` or a control character) is left out; names like `@click`, `:class` and `wire:click` work. Like the title, a value or `class` wrapped in `new HtmlString(...)` is your own HTML and is written as it is, without escaping:

```blade
@sortablelink('name', 'Name', [], ['title' => $user->nickname])  {{-- a " in the nickname can't break the tag --}}
@sortablelink('name', 'Name', [], ['x-data' => '{"open": false}']) {{-- x-data="{&quot;open&quot;: false}" --}}
```

The links also keep the current request's query string (without `sort`, `direction` and `page`). When the current query string and the 3rd parameter share a key, the current value wins by default, so the 3rd parameter only adds keys that are missing. Set `'override_query_string' => true` in the config file to let the 3rd parameter win instead. Then a `null` value drops that key from the link. That lets you keep two sortable tables (tabs) on one page:

```blade
{{-- on /users?tab=users with 'override_query_string' => true --}}
@sortablelink('name', 'Name', ['tab' => 'users'])    {{-- ?tab=users&sort=name&direction=asc --}}
@sortablelink('total', 'Total', ['tab' => 'orders']) {{-- ?tab=orders&sort=total&direction=asc --}}
```

A link toggles between `asc` and `desc` on every click. Put `'direction' => 'asc'` or `'direction' => 'desc'` in the 3rd parameter to make it always sort in that direction instead, for example in a sort menu. Any other value is ignored and the link toggles as usual. The icon and the anchor classes still show how the column is sorted now, not where the link goes:

```blade
@sortablelink('tag', 'A-Z', ['direction' => 'asc'])
@sortablelink('tag', 'Z-A', ['direction' => 'desc'])
```

`default_direction_unsorted` sets the first-click direction for all columns. To set it for one column, fix the direction only while that column is not sorted yet. Later clicks toggle as usual:

```blade
@sortablelink('created_at', 'Date', request('sort') === 'created_at' ? [] : ['direction' => 'desc'])
```

Possible examples and usages of blade extension:

```blade
@sortablelink('name')
@sortablelink('name', 'Username')
@sortablelink('address', trans('fields.address'), ['filter' => 'active, visible'])
@sortablelink('address', trans('fields.address'), ['filter' => 'active, visible'], ['class' => 'btn btn-block', 'rel' => 'nofollow', 'href' => route('my.custom.route')])
```

If you do not fill **Title** (2nd parameter) column name is used instead.

> [!NOTE]
> you can set default formatting function that is applied on **Title** (2nd parameter), by default this is set to [`ucfirst`](http://php.net/manual/en/function.ucfirst.php).

### Sort URL only

**@sortableurl()** prints just the URL a `@sortablelink` would link to, without the `<a>` tag, for example for a `<select>` or for JavaScript:

```blade
@sortableurl('column', ['parameter' => 'smile'], route('my.custom.route'))
```

**Column** (1st) parameter is the same as in `@sortablelink`. The `array()` parameter (2nd) is the same as its 3rd parameter, including a fixed `direction`. The 3rd parameter is an optional custom URL, like the `'href'` attribute of `@sortablelink`. You can omit the 2nd and 3rd parameter. The URL is HTML-escaped, so it can go straight into an attribute:

```blade
<select onchange="location = this.value">
    <option value="@sortableurl('name', ['direction' => 'asc'])">Name A-Z</option>
    <option value="@sortableurl('name', ['direction' => 'desc'])">Name Z-A</option>
</select>
```

In PHP, `\Kyslik\ColumnSortable\SortableLink::url(['name', ['direction' => 'desc']])` returns the same URL, not escaped.

## Configuration in few words

**Sortablelink** blade extension distinguishes between *types* (**numeric**, **amount** and **alpha**) and applies different class for each of them.  

See following snippet:

```php
'columns' => [
    'alpha'   => [
        'rows'  => ['description', 'email', 'name', 'slug'],
        'class' => 'fa fa-sort-alpha',
    ],
    'amount'  => [
        'rows'  => ['amount', 'price'],
        'class' => 'fa fa-sort-amount',
    ],
    'numeric' => [
        'rows'  => ['created_at', 'updated_at', 'level', 'id', 'phone_number'],
        'class' => 'fa fa-sort-numeric',
    ],
],
```

Rest of the [config file](https://github.com/Kyslik/column-sortable/blob/master/src/config/columnsortable.php) should be crystal clear and I advise you to skim it.

## Font Awesome (default font classes)

The default classes are [Font Awesome 4](https://fontawesome.com/v4/icons/) icons: search "sort" there to see the 12 icons used.

### Font Awesome 5

Change the suffix class in the [config file](https://github.com/Kyslik/column-sortable/blob/master/src/config/columnsortable.php) from `-asc`/`-desc` (FA 4) to `-up`/`-down` (FA 5) respectively.

 ```php
/* this is FA 5 compatible.
suffix class that is appended when ascending direction is applied */
'asc_suffix'                    => '-up',

/* suffix class that is appended when descending direction is applied */
'desc_suffix'                   => '-down',
```

> [!NOTE]
> If you haven't published the config yet, follow the [instructions above](#publish-configuration).

### Other icon sets

Font Awesome 6 renamed several sort icons, and other sets such as Bootstrap Icons use their own names. Set `sortable_icon` (unsorted column), `default_icon_set` and the `columns` classes (sorted column), and `asc_suffix` / `desc_suffix` (appended to the sorted column's class) in the config file to match your icon set.

## Full Example

You may be interested in [working example repository](https://github.com/Kyslik/column-sortable-example), where package usage is demonstrated.

### Routes

```php
Route::get('users', [UserController::class, 'index'])->name('users.index');
```

### Controller's `index()` method

```php
public function index(User $user)
{
    $users = $user->sortable()->paginate(10);

    return view('user.index')->withUsers($users);
}
```

You can set default sorting parameters which will be applied when URL is empty.

>**For example**: page is loaded for first time, default direction is [configurable](https://github.com/Kyslik/column-sortable/blob/master/src/config/columnsortable.php#L103) (asc)

```php
$users = $user->sortable('name')->paginate(10);
// produces ->orderBy('users.name', 'asc')

$users = $user->sortable(['name'])->paginate(10); 
// produces ->orderBy('users.name', 'asc')

$users = $user->sortable(['name' => 'desc'])->paginate(10);
// produces ->orderBy('users.name', 'desc')
```

When the URL has both `sort` and `direction` but names a column the model can't sort by, the query is left unsorted. A model can sort by a column that is in `$sortable` (or, when the model has no `$sortable`, in the table), is in `$sortableAs`, or has a hook. For `relation.column` the related model is checked.

To sort by the default instead, as if the URL had no sort, set this in the config file:

```php
'default_for_unknown_column' => true,
```

```php
// ?sort=nope&direction=asc
$users = $user->sortable(['name' => 'desc'])->paginate(10);
// produces ->orderBy('users.name', 'desc')
```

A relation that can't be sorted by still throws, and without a default the model can sort by, the query stays unsorted.

The default also replaces `sort` and `direction` in the request, so links show it. When one page sorts several models by the same URL, set `'allow_request_modification' => false`: otherwise one model's default replaces a sort that another model can use.

### View (_pagination included_)

```blade
@sortablelink('id', 'Id')
@sortablelink('name')

@foreach ($users as $user)
    {{ $user->name }}
@endforeach
{{ $users->withQueryString()->links() }}
```

> [!NOTE]
> Blade doesn't recognize a directive right after a letter, digit or underscore: `Sort@sortablelink('name')` stays as text. After a space or a tag it works: `<th>@sortablelink('name')</th>`.

# HasOne / BelongsTo / MorphOne Relation sorting

## Define hasOne relation

In order to make relation sorting work, you have to define **hasOne()** relation in your model.

```php
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Get the user_detail record associated with the user.
 */
public function detail(): HasOne
{
    return $this->hasOne(UserDetail::class);
}
```

The return type (or a `@return HasOne` docblock) tells the package that `detail` is a relation, see [Which methods count as relations](#which-methods-count-as-relations).

## Define belongsTo relation

> [!NOTE]
> in case there is a self-referencing model (like comments, categories etc.); the joined copy of the table is aliased as `sortable_<table>` and the listed table keeps its name, so your own `where('<table>.<column>', ...)` clauses and scopes such as `SoftDeletes` still filter the listed rows (a `{column}Sortable` hook on such a relation orders by `sortable_<table>.<column>`), for more information see [issue #60](https://github.com/Kyslik/column-sortable/issues/60).

```php
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Get the user that owns the phone.
 */
public function user(): BelongsTo
{
    return $this->belongsTo(User::class);
}
```

In *User* model we define **hasOne** relation to *UserDetail* model (which holds phone number and address details).

## Define morphOne relation

A polymorphic **morphOne()** relation works the same way:

```php
use Illuminate\Database\Eloquent\Relations\MorphOne;

/**
 * Get the user's image.
 */
public function image(): MorphOne
{
    return $this->morphOne(Image::class, 'imageable');
}
```

`?sort=image.src` joins only the images whose `imageable_type` is this model's morph class (its [morph map](https://laravel.com/docs/eloquent-relationships#custom-polymorphic-types) alias if it has one), so images of other models with the same id are left out. *HasMany*, *MorphMany* and *MorphTo* relations can't be sorted by.

## Define `$sortable` arrays

Define `$sortable` array in both models (else, package uses `Schema::hasColumn()` which is an extra database query).

for *User*

```php
public $sortable = ['id', 'name', 'email', 'created_at', 'updated_at'];
```

for *UserDetail*

```php
public $sortable = ['address', 'phone_number'];
```

## Blade and relation sorting

In order to tell package to sort using relation:

```blade
@sortablelink('detail.phone_number', 'phone')
@sortablelink('user.name', 'name')
```

> [!NOTE]
> package works with relation "name" (method) that you define in model instead of table name.

> [!WARNING]
> do not use combination of two different relations at the same time, you are going to get errors that relation is not defined

In config file you can set your own separator in case `.` (dot) is not what you want.

```php
'uri_relation_column_separator' => '.'
```

## Which methods count as relations

The relation name in `?sort=relation.column` comes from the request, and Eloquent resolves a relation by *calling* the model method of that name. So the package checks the name **before** anything is called, and never calls a method to find out whether it is a relation.

If your model defines `$sortableRelations`, **only** the names listed there are accepted:

```php
public $sortableRelations = ['detail', 'user'];
```

Otherwise a name is accepted only when it is a method declared on your model (not by Laravel itself), public, not static, without required parameters, and one of these is true:

- it has a native return type that is an Eloquent relation, e.g. `: HasOne`, `: ?BelongsTo`, `: HasOne|BelongsTo`;
- it has no return type, and its `@return` docblock is a relation: `@return \Illuminate\Database\Eloquent\Relations\HasOne`, `@return HasOne`, `@return BelongsTo<User, $this>`, `@return HasOne|null` (short names mean classes in `Illuminate\Database\Eloquent\Relations`);
- it has neither, and its first statement is `return $this->hasOne(...)` / `return $this->belongsTo(...)` (or another relation builder). The package reads the method's source to check this; it does not execute it.

Anything else, for example a relation that builds the relation in a variable first, a dynamic relation registered with `resolveRelationUsing()`, or a relation inherited from a Laravel trait, throws `ColumnSortableException` with code **1**. Add a return type, or list the relation in `$sortableRelations`.

The `{column}Sortable` hook must be a public method of the model. Methods of the `Sortable` trait itself never count as hooks, also not under an alias, and a column named `scope` never triggers the hook, because that would call `scopeSortable()` again.

## Relation conditions and soft deletes

Sorting by a relation column (hasOne, belongsTo or morphOne) joins the rows the relation itself returns, the same rows `$user->latestLogin` would give:

- conditions in the relation method apply: `->where(...)`, `->limit(...)`, `latestOfMany()`, `oldestOfMany()` and `ofMany()`;
- the related model's global scopes apply, any of them (a tenant scope, for example), and soft-deleted rows (`SoftDeletes`) are left out.

```php
use Illuminate\Database\Eloquent\Relations\HasOne;

// Login uses SoftDeletes.
public function login(): HasOne
{
    return $this->hasOne(Login::class);
}

public function latestLogin(): HasOne
{
    return $this->hasOne(Login::class)->latestOfMany();
}
```

`?sort=latestLogin.ip` lists every user once, sorted by the IP of their latest login that is not deleted. A user without such a login sorts with a NULL IP (first in ascending order on MySQL and SQLite, last on PostgreSQL); with `'join_type' => 'join'` the user is left out of the list. The joined rows keep the table's name (`sortable_<table>` for a self-referencing relation), so your own `where('logins.<column>', ...)` clauses and `{column}Sortable` hooks can use `logins.<column>`. A relation without conditions, whose model has no global scopes, joins the plain table.

> [!NOTE]
> A plain `hasOne()` should have at most one related row per parent. A user with two logins is listed twice by `?sort=login.ip`; use `latestOfMany()` or `oldestOfMany()` to pick one.

The relation's query is built once for the whole list, as for eager loading, so it sees an empty model: `->where('ip', $this->last_ip)` becomes `where ip is null`. The plain table is joined instead, without the relation's conditions and scopes, when:

- the relation's query names a column of the listed table anywhere, in `->whereColumn('logins.ip', '!=', 'users.last_ip')`, in raw SQL, or inside a `whereHas()` on that model;
- the relation's query can't be built, for example because a global scope needs a logged-in user.

To join soft-deleted related rows too, set `with_trashed_relations` in the config file:

```php
'with_trashed_relations' => true,
```

`$sortableWithTrashed` on the listed model (the one you call `sortable()` on) replaces that setting for its relations. Relation names match in any letter case, and `null` uses the config:

```php
public $sortableWithTrashed = ['login']; // only these relations join soft-deleted rows ('login' alone works too)
public $sortableWithTrashed = true;      // every relation of this model
public $sortableWithTrashed = false;     // none, whatever the config says
```

A relation defined with `->withTrashed()`, `->withoutTrashed()` or `->onlyTrashed()` keeps that behaviour, whatever the config or `$sortableWithTrashed` says. `latestOfMany()` picks the latest row among those that are not soft-deleted, whatever these settings say; call `->withTrashed()` before `->latestOfMany()` to pick among all rows.

# ColumnSortable overriding (advanced)

It is possible to override ColumnSortable relation feature, basically you can write your own join(s) / queries and apply `orderBy()` manually.

See example:

```php
class User extends Model
{
    use Sortable;

    public $sortable = ['name'];
    ...

    public function addressSortable($query, $direction)
    {
        return $query->join('user_details', 'users.id', '=', 'user_details.user_id')
                    ->orderBy('address', $direction)
                    ->select('users.*');
    }
    ...
```

Controller is the same `$users = $user->sortable()->paginate(10);`

In view just use `@sortablelink('address')`

> Huge thanks to @neutralrockets and his comments on [#8](https://github.com/Kyslik/column-sortable/issues/8). Another example on how to use overriding is issue [#41](https://github.com/Kyslik/column-sortable/issues/41#issuecomment-250895909).

# Aliasing

It is possible to declare `$sortableAs` array and use it to alias (bypass column exists check), and ignore prefixing with table.

In model (the property must be `public`, so the package can also read it on a related model)

```php
...
public $sortableAs = ['nick_name'];
...
```

In controller

```php
$users = $user->select(['name as nick_name'])->sortable(['nick_name'])->paginate(10);
```

In view

```blade
@sortablelink('nick_name', 'nick')
```

See [#44](https://github.com/Kyslik/column-sortable/issues/44) for more information on aliasing.

## Using `withCount()`

Aliasing lets you sort by a [`withCount()`](https://laravel.com/docs/eloquent-relationships#counting-related-models) column. In the model:

```php
public $sortableAs = ['posts_count'];
```

In the controller:

```php
$users = $user->withCount('posts')->sortable()->paginate(10);
```

In the view:

```blade
@sortablelink('posts_count', 'Posts')
```

Sorting by a relation column (for example `detail.phone_number`) keeps the `posts_count` column too. See [issue #49](https://github.com/Kyslik/column-sortable/issues/49) for more information.

# Exception to catch

Package throws custom exception `ColumnSortableException` with three codes (0, 1, 2).

Code **0** means that `explode()` fails to explode URI parameter "sort" in to two values.
For example: `sort=detail..phone_number` - produces array with size of 3, which causes package to throw exception with code **0**.

Code **1** means that the relation name is not accepted: it does not exist, is not declared in the model, or does not count as a relation (see [Which methods count as relations](#which-methods-count-as-relations)).

Code **2** means that the relation is neither **HasOne** nor **BelongsTo** (for example **HasMany**), so it can't be joined for sorting.

Example how to catch:

```php
...
try {
    $users = $user->with('detail')->sortable(['detail.phone_number'])->paginate(5);
} catch (\Kyslik\ColumnSortable\Exceptions\ColumnSortableException $e) {
    dd($e);
}
```

> [!NOTE]
> I strongly recommend to catch **ColumnSortableException** because there is a user input in question (GET parameter) and any user can modify it in such way that package throws ColumnSortableException with any of the codes above, for example `?sort=detail..phone_number` (code `0`) or `?sort=nope.column` (code `1`).
