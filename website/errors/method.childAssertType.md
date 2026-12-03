---
title: "method.childAssertType"
shortDescription: "An overriding method's @phpstan-assert tags narrow a type less than the overridden method's tags."
ignorable: true
---

## Code example

```php
<?php declare(strict_types = 1);

class Foo
{

	/** @phpstan-assert int $x */
	public function assertInt(mixed $x): void
	{
	}

}

class Bar extends Foo
{

	/** @phpstan-assert string $x */
	public function assertInt(mixed $x): void
	{
	}

}
```

## Why is it reported?

Code that calls `Foo::assertInt()` relies on its [`@phpstan-assert` tags](/writing-php-code/narrowing-types#custom-type-checking-functions-and-methods). After the call, `$x` is treated as `int`. When the object is actually a `Bar`, the overriding method must keep that promise. Otherwise the narrowed type is wrong and code that depends on it may crash.

An overriding method has to narrow each expression at least as much as the parent method does in every situation:

- after the call, for `@phpstan-assert`
- when it returns `true`, for `@phpstan-assert-if-true`
- when it returns `false`, for `@phpstan-assert-if-false`

Conditional tags also narrow the opposite branch to the negated type. A child method therefore cannot change the type of a `@phpstan-assert-if-true` tag in either direction, unless it never returns `false`.

Assert tags are inherited only when the overriding method has none of its own. Once a child method adds any assert tag, it must repeat the parent's tags it still wants to keep. Otherwise it does not narrow the expression at all, and PHPStan reports this:

> Method Bar::both() does not narrow $y when it returns true, but overridden method Foo::both() narrows it to string.

Asserting a narrower type than the parent (for example `positive-int` with the unconditional `@phpstan-assert` instead of `int`), or adding assertions about other parameters, is allowed.

This rule is currently available in [Bleeding Edge](/blog/what-is-bleeding-edge).

## How to fix it

Make the child's assertion compatible with the parent's:

```diff-php
 class Bar extends Foo
 {

-	/** @phpstan-assert string $x */
+	/** @phpstan-assert positive-int $x */
 	public function assertInt(mixed $x): void
 	{
 	}

 }
```

When the child method adds its own tags, repeat the parent's tags as well:

```diff-php
 class Bar extends Foo
 {

 	/**
 	 * @phpstan-assert-if-true int $x
+	 * @phpstan-assert-if-true string $y
 	 */
 	public function both(mixed $x, mixed $y): bool
 	{
 		return is_int($x) && is_string($y);
 	}

 }
```

If the child method should keep the parent's behaviour, remove its tags so the parent's tags are inherited.
