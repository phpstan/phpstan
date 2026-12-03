---
title: "missingType.return"
shortDescription: "Function or method has no return type declaration."
ignorable: true
autofixable: true
---

## Code example

```php
<?php declare(strict_types = 1);

function findUser(int $id)
{
	// ...
}
```

## Why is it reported?

The function or method has no return type specified, either as a native PHP return type or through a `@return` PHPDoc tag. Without a return type, PHPStan treats the return value as `mixed`, which limits its ability to detect type errors at call sites.

## How to fix it

Add a native return type declaration:

```diff-php
-function findUser(int $id)
+function findUser(int $id): ?User
 {
 	// ...
 }
```

If native return types cannot be used (e.g. for backward compatibility), add a `@return` PHPDoc tag:

```diff-php
+/** @return User|null */
 function findUser(int $id)
 {
 	// ...
 }
```

With [bleeding edge](/blog/what-is-bleeding-edge) enabled, running PHPStan with [`--fix`](/user-guide/command-line-usage#--fix%2C---fix-ignored) adds the return type inferred from the function body, as a native type and, when the native type is less precise, a `@return` PHPDoc tag. Methods that can be overridden are fixed only when [`projectType`](/config-reference#projecttype) is `closed`, so that the overriding methods stay compatible.

Learn more about return types in [PHPDoc Basics](/writing-php-code/phpdocs-basics) and [PHPDoc Types](/writing-php-code/phpdoc-types).
