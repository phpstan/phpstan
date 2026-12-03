---
title: "return.tooWideBool"
shortDescription: "Function declares bool return type but only ever returns true or only false."
ignorable: true
autofixable: true
---

## Code example

```php
<?php declare(strict_types = 1);

/** @return bool */
function alwaysTrue(): bool
{
	if (rand(0, 1)) {
		return true;
	}

	return true;
}
```

## Why is it reported?

The function or method declares `bool` as its return type, but PHPStan has determined that only one of the two boolean values (`true` or `false`) is ever actually returned. The return type is wider than necessary because one of the boolean values is never returned.

In the example above, every code path returns `true`, so the return type should be narrowed from `bool` to `true`.

## How to fix it

Narrow the return type to the specific boolean literal type that is actually returned (PHP 8.2+):

```diff-php
-function alwaysTrue(): bool
+function alwaysTrue(): true
 {
 	if (rand(0, 1)) {
 		return true;
 	}

 	return true;
 }
```

On older PHP versions, the `true` standalone type is not available natively. Use a PHPDoc `@return` tag instead:

```diff-php
-/** @return bool */
+/** @return true */
 function alwaysTrue(): bool
```

Learn more: [PHPDoc Types](/writing-php-code/phpdoc-types)

With [bleeding edge](/blog/what-is-bleeding-edge) enabled, running PHPStan with [`--fix`](/user-guide/command-line-usage#--fix%2C---fix-ignored) narrows `bool` to `true` or `false`, in the native return type where the PHP version allows it, and in the `@return` PHPDoc tag otherwise.

Public and protected methods that can be overridden depend on the [`projectType`](/config-reference#projecttype) configuration parameter. With the default `open`, classes outside the analysed paths might override them and return the other value, so they are not reported unless [`checkTooWideReturnTypesInProtectedAndPublicMethods`](/config-reference#checktoowidereturntypesinprotectedandpublicmethods) is enabled. With `closed`, PHPStan checks them against all the methods that override them, reports `bool` only when neither the method nor anything overriding it returns the other value, and the fix keeps the overriding methods compatible.
