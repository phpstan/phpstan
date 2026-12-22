---
title: Narrowing Types
searchKeywords:
  - assert
  - tagged union
  - isset
---

Narrowing a type is usually needed when we have a [union type](/blog/union-types-vs-intersection-types) like `bool|int` and we want to work only with one of the types in a branch. Other use case for narrowing is when we want to execute code only for a specific subtype, for example when we're interested only in `InvalidArgumentException` but we've got `Exception` in a variable.

PHPStan understands the checks you already write in PHP. The narrowed type applies wherever the check is known to hold: in the branch of an `if` or a ternary, in the right side of `&&`, in a `while` loop, in an arm of `match`, after an [early return](#early-return), and after an `assert()` call.

Quick reference
----------------------

These are some of the checks that narrow types, with the types PHPStan infers when they succeed:

| Check | Type before | Type after |
|---|---|---|
| `$v !== null` | `Foo\|null` | `Foo` |
| `$v instanceof Foo` | `object` | `Foo` |
| `is_string($v)` | `int\|string` | `string` |
| `$v > 5 && $v <= 10` | `int` | `int<6, 10>` |
| `if ($v)`, `!empty($v)` | `string` | `non-falsy-string` |
| `$v !== ''`, `strlen($v) > 0` | `string` | `non-empty-string` |
| `str_starts_with($v, 'foo')` | `string` | `non-falsy-string` |
| `is_numeric($v)`, `ctype_digit($v)` | `string` | `numeric-string` |
| `class_exists($v)` | `string` | `class-string` |
| `in_array($v, ['x', 'y'], true)` | `string` | `'x'\|'y'` |
| `$v !== []`, `count($v) > 0` | `list<int>` | `non-empty-list<int>` |
| `count($v) === 2` | `list<int>` | `array{int, int}` |
| `array_is_list($v)` | `array<int>` | `list<int>` |
| `isset($v['name'])` | `array{name?: string\|null}` | `array{name: string}` |
| `method_exists($v, 'foo')` | `object` | `object&hasMethod(foo)` |

If you're not sure what a check does, ask PHPStan with [`\PHPStan\dumpType($v)`](/user-guide/troubleshooting-types#debugging).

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

You can also take advantage of [advanced PHPDoc types in `@param` and `@return`](/writing-php-code/phpdoc-types). Also check out [Generics](/writing-php-code/generics).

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

Early return
----------------------

When a branch ends with `return`, `throw`, `continue`, `break`, or a call to a function that [never returns](/writing-php-code/phpdoc-types#bottom-type), the opposite of its condition applies to the rest of the code:

```php
function process(?Order $order): void
{
    if ($order === null) {
        return;
    }

    // $order is Order
}
```

Array keys and array shapes
----------------------

`isset()`, `array_key_exists()`, and the `??` operator check whether a key exists. `isset()` and `??` also rule out `null`:

```php
/** @param array{id: int, name?: string|null} $row */
function doFoo(array $row): void
{
    if (array_key_exists('name', $row)) {
        // $row is array{id: int, name: string|null}
    }

    if (isset($row['name'])) {
        // $row is array{id: int, name: string}
    }
}
```

`preg_match()` narrows the array with matches according to the regular expression. Groups that might not match are optional:

```php
if (preg_match('/(a)(b)?/', $s, $matches)) {
    // $matches is array{0: non-falsy-string, 1: 'a', 2?: 'b'}
}
```

Tagged unions
----------------------

When several [array shapes](/writing-php-code/phpdoc-types#array-shapes) in a union have the same key with different literal values, checking that key picks the matching shape:

```php
/**
 * @phpstan-type Pizza array{type: 'pizza', toppings: list<string>}
 * @phpstan-type Pasta array{type: 'pasta', sauce: string}
 */
class Kitchen
{
    /** @param Pizza|Pasta $meal */
    public function cook(array $meal): void
    {
        if ($meal['type'] === 'pizza') {
            // $meal is array{type: 'pizza', toppings: list<string>}
        } else {
            // $meal is array{type: 'pasta', sauce: string}
        }
    }
}
```

`isset($meal['toppings'])` works too, because only one of the shapes has that key.

match and switch
----------------------

Each arm of `match` narrows the type, and it also removes the matched values from the arms below it:

```php
enum Suit
{
    case Hearts;
    case Spades;
    case Clubs;
}

function doFoo(Suit $suit): void
{
    match ($suit) {
        Suit::Hearts => doHearts($suit), // $suit is Suit::Hearts
        default => doBlack($suit), // $suit is Suit::Clubs|Suit::Spades
    };
}
```

`match (true)` and `switch (true)` do the same with any condition:

```php
echo match (true) {
    $value instanceof DateTimeInterface => $value->format('c'),
    is_array($value) => count($value),
    default => $value, // $value isn't DateTimeInterface nor array
};
```

Conditions saved in a variable
----------------------

You can save the result of a check and use it later. PHPStan remembers how the two variables are related, until one of them changes:

```php
$isString = is_string($value);

if ($isString) {
    // $value is string
}
```

Filtering arrays
----------------------

`array_filter()` narrows the type of the values with its callback, no matter if it's an arrow function, a closure, or a first-class callable:

```php
/** @param list<int|null> $values */
function doFoo(array $values): void
{
    $a = array_filter($values, fn ($value) => $value !== null); // array<int<0, max>, int>
    $b = array_filter($values, is_int(...)); // array<int<0, max>, int>
}
```

The result is no longer a list, because `array_filter()` preserves keys. Call `array_values()` on it to get a list again.

When narrowing is lost
----------------------

A narrowed type of a variable is valid until you assign something else to the variable. Properties and return values of methods can also change when you call a method on the object, or when you pass the object to a function. That's why PHPStan forgets what it knew about them after a call that [has side effects](/writing-php-code/describing-functions#impure-functions):

```php
if ($person->name !== null) {
    // $person->name is string
    $person->update();
    // $person->name is string|null again
}
```

Methods that return `void` are always considered to have side effects. To keep the narrowed type, save the value in a variable:

```php
$name = $person->name;
if ($name !== null) {
    $person->update();
    // $name is still string
}
```

[Learn more about remembering and forgetting returned values »](/blog/remembering-and-forgetting-returned-values)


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

Use PHPDoc tags `@phpstan-assert`, `@phpstan-assert-if-true`, and `@phpstan-assert-if-false` to tell PHPStan about what's going on inside the called function and how types are narrowed. Besides arguments, it also supports narrowing types of properties and returned values from other methods on the same object.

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

These `@phpstan-assert` tags also seamlessly work with [generics](/writing-php-code/generics):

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

The tags can describe more than the arguments of the call:

```php
class User
{
    public ?string $email = null;

    /** @phpstan-assert-if-true Admin $this */
    public function isAdmin(): bool
    {
        return $this instanceof Admin;
    }
}

/** @phpstan-assert !null $user->email */
function checkHasEmail(User $user): void
{
    if ($user->email === null) {
        throw new \Exception('User has no email.');
    }
}
```

After `checkHasEmail($user)`, `$user->email` is `string`. If `$user->isAdmin()` returns `true`, `$user` is `Admin`.

If your function takes a condition, like PHP's own `assert()` does, use the type `true`. Everything that has to hold for the condition to be `true` is then narrowed:

```php
/** @phpstan-assert true $condition */
function invariant(bool $condition): void
{
    if (!$condition) {
        throw new \LogicException();
    }
}

function doFoo(mixed $value): void
{
    invariant(is_string($value) && $value !== '');
    // $value is non-empty-string
}
```

The asserted type can also depend on another argument. [Learn more about conditional types »](/writing-php-code/conditional-types#conditional-types-in-other-tags)

### Property hooks

<div class="text-xs inline-block border border-green-600 text-green-800 bg-green-100 rounded px-1 mb-4">Available in PHPStan 2.4.0</div>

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

<div class="text-xs inline-block border border-green-600 text-green-800 bg-green-100 rounded px-1 mb-4">Available in PHPStan 2.4.0</div>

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
