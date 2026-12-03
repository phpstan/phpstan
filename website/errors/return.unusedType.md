---
title: "return.unusedType"
shortDescription: "Declared return type contains a union member that is never returned."
ignorable: true
autofixable: true
---

## Code example

```php
<?php declare(strict_types = 1);

function doFoo(int $i): int|string
{
	if ($i > 0) {
		return $i;
	}

	return $i * -1;
}
```

## Why is it reported?

The declared return type contains a union type member that is never actually returned by the function or method. In the example above, the function declares `int|string` as its return type, but every code path returns an `int` value. The `string` part of the union is unused and makes the type declaration wider than necessary.

A too-wide return type reduces the type information available to callers, potentially forcing them to add unnecessary type checks.

## How to fix it

Narrow the return type by removing the type that is never returned:

```diff-php
 <?php declare(strict_types = 1);

-function doFoo(int $i): int|string
+function doFoo(int $i): int
 {
 	if ($i > 0) {
 		return $i;
 	}

 	return $i * -1;
 }
```

With [bleeding edge](/blog/what-is-bleeding-edge) enabled, running PHPStan with [`--fix`](/user-guide/command-line-usage#--fix%2C---fix-ignored) removes the types that are never returned from the native return type and from the `@return` PHPDoc tag.

Public and protected methods that can be overridden depend on the [`projectType`](/config-reference#projecttype) configuration parameter. With the default `open`, classes outside the analysed paths might override them and return the other type, so they are not reported unless [`checkTooWideReturnTypesInProtectedAndPublicMethods`](/config-reference#checktoowidereturntypesinprotectedandpublicmethods) is enabled. With `closed`, PHPStan checks them against all the methods that override them, reports only the types that neither the method nor anything overriding it returns, and the fix keeps the overriding methods compatible.

If the broader return type is intentional because the function may return the other type in the future, consider keeping the type and reviewing whether the implementation is complete.
