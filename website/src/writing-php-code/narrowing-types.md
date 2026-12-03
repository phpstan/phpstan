---
title: Narrowing Types
searchKeywords:
  - assert
---

Narrowing a type is usually needed when we have a [union type](/blog/union-types-vs-intersection-types) like `bool|int` and we want to work only with one of the types in a branch. Other use case for narrowing is when we want to execute code only for a specific subtype, for example when we're interested only in `InvalidArgumentException` but we've got `Exception` in a variable.

PHPStan supports several ways of narrowing types.

PHPDocs and native types
----------------------

The best way is to avoid this issue altogether. By using precise parameter types and asking for only the one type we want to work with, we don't need to do any further type-narrowing in the function body:

```php
function doFoo(Article $a): void
{
	// it only makes sense for this function to accept Articles
	// do not make the parameter type unnecessarily wide enough
}
```

Same applies to return types. Inform the code that calls your function about the precise type it returns:

```php
function doBar(): Article
{
	// write functions that only return a single precise type
	// and not a general "object" or "mixed"

	// ...
	return $article;
}
```

You can also take advantage of [advanced PHPDoc types in `@param` and `@return`](/writing-php-code/phpdoc-types). Also check out [Generics](/blog/generics-by-examples).

Strict comparison operators
----------------------

In case of scalar values type can be narrowed using `===` and `!==` operators:

```php
if ($stringOrBool === true) {
    // $stringOrBool is true here
}
```

These operators can either be used in conditions, or in an `assert()` call:

```php
assert($stringOrBool === true);

// $stringOrBool is true after the assert() call
```

Type-checking functions
----------------------

* `is_array()`
* `is_bool()`
* `is_callable()`
* `is_float()` / `is_double()` / `is_real()`
* `is_int()` / `is_integer()` / `is_long()`
* `is_numeric()`
* `is_iterable()`
* `is_null()`
* `is_object()`
* `is_resource()`
* `is_scalar()`
* `is_string()`
* `is_subclass_of()`
* `is_a()`

These functions can either be used in conditions, or in an `assert()` call.

instanceof operator
----------------------

```php
// $exception is Exception
if ($exception instanceof \InvalidArgumentException) {
    // $exception is \InvalidArgumentException
}
```

The `instanceof` operator can either be used in conditions, or in an `assert()` call.


PHPDoc Types
----------------------

The best way to enforce more specific types throughout your codebase is to [use them in PHPDocs](/writing-php-code/phpdoc-types) and have them checked by PHPStan.

For example: If you call a function from your code that requires a `non-empty-string`:

> `Parameter #1 $contents of function doFoo() expects non-empty-string, string given.`

You can eliminate the empty string `''` before proceeding further with a call like `assert($s !== '')`, but that still allows your function to be called with `''` and crash after the fact.

If you also annotate your function with `@param non-empty-string $s`, this spreads the type throughout your whole codebase, making it overall safer.

Custom type-checking functions and methods
----------------------

Let's consider a custom type-checking function like this:

```php
public function foo(object $object): void
{
    $this->checkType($object);
    $object->doSomething(); // Call to an undefined method object::doSomething().
}

public function checkType(object $object): void
{
    if (!$object instanceof BarService) {
        throw new WrongObjectTypeException();
    }
}
```

During the analysis of the `foo()` method, PHPStan doesn't understand that the type of `$object` was narrowed to `BarService` because it doesn't descend to called functions and symbols, it just reads their typehints and PHPDocs.

PHPStan 1.9.0 and newer supports custom PHPDoc tags `@phpstan-assert`, `@phpstan-assert-if-true`, `@phpstan-assert-if-false` to tell the analyzer about what's going on inside the called function and how types are narrowed. Besides arguments, it also supports narrowing types of properties and returned values from other methods on the same object.

```php
public function foo(object $object): void
{
    $this->checkType($object);
    $object->doSomething(); // No error
    \PHPStan\dumpType($object); // BarService
}

/** @phpstan-assert BarService $object */
public function checkType(object $object): void
{
    if (!$object instanceof BarService) {
        throw new WrongObjectTypeException();
    }
}
```

If the called function doesn't throw an exception, but indicates the type via `bool` return type:

```php
public function foo(mixed $arg): void
{
    if ($this->isStdClass($arg)) {
        \PHPStan\dumpType($arg); // stdClass
    }
}

/** @phpstan-assert-if-true \stdClass $arg */
public function isStdClass(mixed $arg): bool
{
    return $arg instanceof \stdClass;
}
```

These `@phpstan-assert` tags also seamlessly work with [generics](/blog/generics-in-php-using-phpdocs):

```php
/**
 * @template T of object
 * @param class-string<T> $class
 * @phpstan-assert-if-true T $object
 */
public function isObjectOfClass(string $class, object $object): bool
{
    return $object instanceof $class;
}
```

Type negation is also supported:

```php
/**
 * @phpstan-assert !string $arg
 */
public function checkNotString(mixed $arg): void
{
    if (is_string($arg)) {
        throw new \Exception();
    }
}
```

When an object has "hassers" and "getters", PHPStan can be informed about their relation:

```php
/** @phpstan-assert-if-true !null $this->getName() */
public function hasName(): bool
{
    return $this->name !== null;
}

public function getName(): ?string
{
    return $this->name;
}
```

### Property hooks

<div class="text-xs inline-block border border-green-600 text-green-600 bg-green-100 rounded px-1 mb-4">Available in PHPStan 2.4.0</div>

The same tags can also be written above a `get` [property hook](https://www.php.net/manual/en/language.oop5.property-hooks.php) (PHP 8.4+). They narrow types when the property is read, just like when a method is called. `$this` refers to the object the property is read from:

```php
class Article
{
    public ?string $sponsorName = null;

    public ?string $sponsorUrl = null;

    public bool $sponsored {
        /**
         * @phpstan-assert-if-true !null $this->sponsorName
         * @phpstan-assert-if-true !null $this->sponsorUrl
         */
        get => $this->sponsorName !== null && $this->sponsorUrl !== null;
    }
}

function doFoo(Article $article): void
{
    if ($article->sponsored) {
        \PHPStan\dumpType($article->sponsorName); // string
        \PHPStan\dumpType($article->sponsorUrl); // string
    }
}
```

The tags belong above the `get` hook, not above the property itself. PHPStan reports assert tags written above a property (`assert.property`) or above a `set` hook (`assert.setHook`). A `get` hook without its own tags inherits them from the `get` hook it overrides, including abstract `{ get; }` hooks declared in interfaces.

Equality assertions
-------------------

`@phpstan-assert-if-true` narrows types in **both** the `true` and `false` branches by default. In the `false` branch, PHPStan assumes the *negation* of your assertion—if you assert `Admin`, it assumes `null` when false. `@phpstan-assert-if-false` works the same way the other way around: its negation applies in the `true` branch. When a method has more than one such tag, see [Several conditional assertions](#several-conditional-assertions).

This breaks down when your method can return `false` for multiple reasons:
```php
/**
 * @phpstan-assert-if-true Admin $this->admin
 */
public function isAdmin(): bool
{
    return $this->admin !== null && $this->admin->active === true;
}

// ...

if ($user->isAdmin()) {
    // $user->admin is narrowed to Admin
} else {
    // $user->admin is narrowed to null
    // ...but $user->admin might actually be an inactive Admin!
}
```

Here, `isAdmin()` returns `false` when:

1. `$this->admin` is `null`, OR
2. `$this->admin` exists but `active` is `false`

PHPStan doesn't know about condition #2. It sees `false` and concludes `$this->admin` must be `null` - which is incorrect. This can cause errors like "Call to function x() will always evaluate to true."

### The `=` operator

Prefixing the type with `=` disables narrowing in the `false` branch:
```php
/**
 * @phpstan-assert-if-true =Admin $this->admin
 */
public function isAdmin(): bool
{
    return $this->admin !== null && $this->admin->active === true;
}

// ...

if ($user->isAdmin()) {
    // $user->admin is narrowed to Admin
} else {
    // $user->admin is not narrowed and stays Admin|null
}
```

Use `=` when your method's `false` return value doesn't guarantee the negation of your assertion.

### Several conditional assertions

<div class="text-xs inline-block border border-green-600 text-green-600 bg-green-100 rounded px-1 mb-4">Available in PHPStan 2.4.0</div>

Several `@phpstan-assert-if-true` tags above one method say that **all** of them hold when it returns `true`. A `false` result then only says that **at least one** of them does not hold, so PHPStan does not negate each tag on its own:

* When the tags are about different expressions, the `false` branch is not narrowed at all.
* When the tags are about the same expression, the `false` branch is narrowed by the negation of all of them together. For `@phpstan-assert-if-true int|string $v` and `@phpstan-assert-if-true int|float $v`, `$v` is `int` when the method returns `true`, and not `int` when it returns `false`.

```php
/**
 * @phpstan-assert-if-true !null $this->name
 * @phpstan-assert-if-true !null $this->email
 */
public function hasContact(): bool
{
    return $this->name !== null && $this->email !== null;
}

// ...

if ($user->hasContact()) {
    // $user->name and $user->email are narrowed to string
} else {
    // neither is narrowed, both stay string|null:
    // a false result might mean only one of them is null
}
```

The same goes for several `@phpstan-assert-if-false` tags in the `true` branch. Tags with the `=` operator are left out: they never narrow the other branch, and the remaining tags are negated without them.

When the other result does say something about each expression, write it down with tags for that result:

```php
/**
 * @phpstan-assert-if-true array{} $this->toArray()
 * @phpstan-assert-if-true 0 $this->count()
 * @phpstan-assert-if-false non-empty-list<Item> $this->toArray()
 * @phpstan-assert-if-false int<1, max> $this->count()
 */
public function isEmpty(): bool
{
    return $this->items === [];
}

// ...

if ($collection->isEmpty()) {
    return;
}

// $collection->toArray() is non-empty-list<Item>
// $collection->count() is int<1, max>
```

Type-specifying extensions
----------------------

Instead of writing custom PHPDoc tags, you can also implement a custom [type-specifying extension](/developing-extensions/type-specifying-extensions).

Narrowing types can also be performed by assertion libraries like [webmozart/assert](https://github.com/webmozart/assert) and [beberlei/assert](https://github.com/beberlei/assert). You can install [PHPStan extensions](/user-guide/extension-library) for these libraries so that PHPStan can understand how these custom function calls narrow down types.
