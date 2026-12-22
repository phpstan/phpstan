---
title: Describing Functions
---

Parameter and return types are only a part of what PHPStan can know about a function or a method. The tags on this page describe the rest: exceptions, how callbacks are used, parameters passed by reference, and side effects.

The types themselves are covered in [PHPDocs Basics](/writing-php-code/phpdocs-basics) and [PHPDoc Types](/writing-php-code/phpdoc-types). For functions that check types, see [Narrowing Types](/writing-php-code/narrowing-types#custom-type-checking-functions-and-methods).

Variadic functions
-------------------------

This allows specifying functions or methods which have a variable amount of parameters (available since [PHP 5.6](https://www.php.net/manual/en/migration56.new-features.php)).

Your code can look like this:

```php
/**
 * @param string $arg
 * @param string ...$additional
 */
function foo($arg, ...$additional)
{

}
```

Exceptions
-------------

Functions and methods can be marked as throwing an exception with `@throws`:

```php
/**
 * @throws \InvalidArgumentException
 */
function doFoo(): void
{
    // ...
}
```

Use `@throws void` to say that a function never throws.

This is useful for [precise analysis of try-catch-finally](/blog/precise-try-catch-finally-analysis) blocks, and also for bringing exceptions under control by enforcing [documentation and handling of checked exceptions](/blog/bring-your-exceptions-under-control).

Callables
-------------

Aside from describing [callable signatures in PHPDoc types](/writing-php-code/phpdoc-types#callables), PHPStan also supports declaring whether the callable is executed immediately or saved for later when passed into a function or a method.

By default PHPStan considers callables passed into function calls to be executed immediately, and callables passed into object method calls to be executed later. These defaults can be overridden with `@param-immediately-invoked-callable` and `@param-later-invoked-callable` PHPDoc tags:

```php
/**
 * @param-later-invoked-callable $cb
 */
function acceptCallableAndCallLater(callable $cb): void
{
    // ...
}

class Foo
{
	/**
	 * @param-immediately-invoked-callable $cb
	 */
	public function acceptAndCallCallableNow(callable $cb): void
	{

	}
}
```

When passing a closure (an anonymous function or an arrow function) into a function/method that binds the closure to a different object, changing the meaning of `$this` inside the closure, you can use `@param-closure-this` PHPDoc tag to declare what `$this` is going to be when this closure is called:

```php
/**
 * @param-closure-this Bar $cb
 */
function doFoo(Closure $cb): void
{
	$cb->call(new Bar());
}

doFoo(function () {
	// $this is Bar
});
```

PHPStan also supports changing the meaning of `$this` inside a closure with an [extension](/developing-extensions/closure-extensions#parameter-closure-this).

Setting parameter type passed by reference
---------------

PHPDoc tag `@param-out` can be used to set a parameter type passed by reference:

```php
/**
 * @param-out int $i
 */
function foo(mixed &$i): void
{
    $i = 5;
}

foo($a);
\PHPStan\dumpType($a); // int
```

When the output type depends on the arguments passed to the call, use a [conditional type](/writing-php-code/conditional-types#conditional-types-in-other-tags), or write a [parameter out type extension](/developing-extensions/parameter-out-type-extensions) to resolve it dynamically.

Change type of current object after calling a method
---------------

PHPDoc tags `@phpstan-self-out` or `@phpstan-this-out` can be used to change the type of the current object after calling a method on it. This is useful for generic mutable objects.

```php
/**
 * @template TValue
 */
class Collection
{

	// ...

	/**
	 * @template TItemValue
	 * @param TItemValue $item
	 * @phpstan-self-out self<TValue|TItemValue>
	 */
	public function add($item): void
	{
		// ...
	}

}

/** @param Collection<int> $c */
function foo(Collection $c, string $s): void
{
	$c->add($s);
	\PHPStan\dumpType($c); // Collection<int|string>
}
```

Impure functions
---------------

By default, [PHPStan considers all functions that return a value to be pure](/blog/remembering-and-forgetting-returned-values). That means that a second call to the same function in the same scope will return the same narrowed type. If you have a function that may return different values on successive calls based on a global state like a random number generator, database, or time, then the function is impure. You can tell PHPStan about impure functions and methods with the `@phpstan-impure` tag:

```php
/** @phpstan-impure */
function impureFunction(): bool
{
    return rand(0, 1) === 0 ? true : false;
}
```

The `@phpstan-pure` tag is also available should you need it, for example if you've set `rememberPossiblyImpureFunctionValues: false` in your configuration file. See [Config Reference](/config-reference#rememberpossiblyimpurefunctionvalues) for more details.

<div class="text-xs inline-block border border-green-600 text-green-800 bg-green-100 rounded px-1 mb-4">Available in PHPStan 2.1.39</div>

For classes where all methods are impure (or pure), you can use the `@phpstan-all-methods-impure` tag (or `@phpstan-all-methods-pure`) at the class level. Individual methods can still override the class-level setting by using `@phpstan-pure` or `@phpstan-impure` on specific methods.

```php
/** @phpstan-all-methods-impure */
class UserRepository
{
	public function findById(int $id): ?User { ... }
	public function findAll(): array { ... }
	public function count(): array { ... }

	/** @phpstan-pure */
	public function buildCacheKey(int $id): string { ... }
}
```

Conditionally pure functions
---------------

<div class="text-xs inline-block border border-green-600 text-green-800 bg-green-100 rounded px-1 mb-4">Available in PHPStan 2.2</div>

A higher-order function that accepts a callable is only pure when the callable it receives is itself pure — much like how PHP's own `array_map()` behaves. Use the `@pure-unless-callable-is-impure` tag to mark a function or method as pure unless the callable passed to the named parameter is impure:

```php
/**
 * @param callable(int): int $f
 * @param array<int> $arr
 * @return array<int>
 * @pure-unless-callable-is-impure $f
 */
function myMap(callable $f, array $arr): array
{
	$result = [];
	foreach ($arr as $i => $v) {
		$result[$i] = $f($v);
	}

	return $result;
}
```

When `myMap()` is called with a pure callback, PHPStan treats the whole call as pure. If the passed callback has side effects, the call is considered impure instead. The tag is inherited by overriding methods, and keeps applying to the matching parameter even when a child class renames it.

<div class="text-xs inline-block border border-green-600 text-green-800 bg-green-100 rounded px-1 mb-4">Available in PHPStan 2.3.0</div>

Some functions are only impure because they write to an optional by-reference parameter, like the `$count` parameter of PHP's own `str_replace()`. Use the `@pure-unless-parameter-passed` tag to mark a function or method as pure unless an argument is passed for the named parameter:

```php
/**
 * @param-out int $count
 * @pure-unless-parameter-passed $count
 */
function myReplace(string $subject, int &$count = 0): string
{
	$count = 1;

	return $subject;
}
```

A call like `myReplace($s)` is treated as pure, but `myReplace($s, $count)` is impure. Writing to the flagged parameter in the function body doesn't count as a side effect, but the rest of the body still has to be pure. The flagged parameter has to be optional and passed by reference, or PHPStan reports an error. Like `@pure-unless-callable-is-impure`, this tag is inherited by overriding methods, and the two tags can be used together on the same function.

No named arguments
---------------

PHPDoc tag `@no-named-arguments` can be put above a function, method, or class to prevent callers from using named arguments. When applied to a class, it affects all methods of that class.

```php
/**
 * @no-named-arguments
 */
function foo(int $i): void
{
}

foo(i: 5); // Error: Function foo() invoked with named argument $i, but it's not allowed.
foo(5); // OK
```

This is useful for library authors who want to be able to rename parameters in future versions without breaking callers.
