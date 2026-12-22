---
title: Conditional Types
searchKeywords:
  - conditional return type
  - type predicate
---

A conditional type chooses between two types based on another type. It's written as `($parameter is Type ? TypeIfTrue : TypeIfFalse)`, including the parentheses. It's a simpler alternative to [generics](/writing-php-code/generics) if you just want to describe if-else logic.

Conditional return types
-------------------------

The most common use is a return type that depends on an argument:

```php
/**
 * @return ($size is positive-int ? non-empty-array : array)
 */
function fillArray(int $size): array
{
	...
}
```

The condition can also be negated with `is not`:

```php
/**
 * @return ($value is not null ? string : never)
 */
function stringify(mixed $value): string
{
	...
}
```

It can be combined with generics as well in both the condition and the if-else types:

```php
/**
 * @template T of int|array<int>
 * @param T $id
 * @return (T is int ? static : array<static>)
 */
public function fetch(int|array $id)
{
	...
}
```

Conditional types can be nested to choose from more than two types:

```php
/**
 * @return ($format is 'json' ? string : ($format is 'array' ? array<string, mixed> : null))
 */
function export(string $format): string|array|null
{
	...
}
```

Conditions about the current object
-------------------------

The condition can also ask about `$this`. That's useful in [generic](/writing-php-code/generics) classes, where the result depends on the type argument of the object:

```php
/**
 * @template T
 */
class Option
{
	/**
	 * @return ($this is self<never> ? true : false)
	 */
	public function isEmpty(): bool
	{
		...
	}
}
```

Conditional types in other tags
-------------------------

Conditional types aren't limited to `@return`. Use them in `@param` when the type of one parameter depends on another one:

```php
/**
 * @param ($encrypted is true ? non-empty-string : null) $key
 */
function save(string $data, bool $encrypted, ?string $key): void
{
	if ($encrypted) {
		// $key is non-empty-string
	}
}

save('data', true, 'secret'); // OK
save('data', true, null); // Error: expects non-empty-string, null given.
```

PHPStan checks the combination when the function is called, and narrows the type inside the function when you check the other parameter.

They also work in:

* [`@param-out`](/writing-php-code/describing-functions#setting-parameter-type-passed-by-reference): `@param-out ($asInt is true ? int : string) $result`
* [`@phpstan-assert`](/writing-php-code/narrowing-types#custom-type-checking-functions-and-methods): `@phpstan-assert ($nullable is true ? string|null : string) $value`
* [`@param-closure-this`](/writing-php-code/describing-functions#callables): `@param-closure-this ($admin is true ? AdminPanel : Panel) $callback`

<div class="text-xs inline-block border border-green-600 text-green-800 bg-green-100 rounded px-1 mb-4">Available in PHPStan 2.2.15</div>

* [`@throws`](/writing-php-code/describing-functions#exceptions): `@throws ($strict is true ? InvalidArgumentException : void)`
* [`@phpstan-self-out`](/writing-php-code/describing-functions#change-type-of-current-object-after-calling-a-method): `@phpstan-self-out ($size is 0 ? EmptyCollection : NonEmptyCollection)`

Type predicates in callables
-------------------------

<div class="text-xs inline-block border border-green-600 text-green-800 bg-green-100 rounded px-1 mb-4">Available in PHPStan 2.2.3</div>

A callable that checks the type of its argument can be described with a conditional return type that refers to the callable's own parameter. PHPStan then narrows the argument when the callable returns `true`:

```php
/**
 * @param callable(mixed $value): ($value is int ? true : false) $isInt
 */
function doFoo(callable $isInt, mixed $x): void
{
	if ($isInt($x)) {
		// $x is int
	}
}
```

To do the same for a named function or a method, use [`@phpstan-assert-if-true`](/writing-php-code/narrowing-types#custom-type-checking-functions-and-methods).

When a conditional type isn't enough
-------------------------

If the type depends on something PHPDocs can't express, like the contents of a configuration file, write a [dynamic return type extension](/developing-extensions/dynamic-return-type-extensions).
