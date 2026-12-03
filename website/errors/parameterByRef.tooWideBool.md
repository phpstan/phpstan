---
title: "parameterByRef.tooWideBool"
shortDescription: "By-reference parameter is typed as bool but only one of true or false is ever assigned."
ignorable: true
---

## Code example

```php
<?php declare(strict_types = 1);

function setFlag(bool &$flag): void
{
	$flag = true;
}
```

## Why is it reported?

The function declares a by-reference parameter with type `bool`, but only ever assigns `true` to it. The `false` value is never assigned, making the `bool` type wider than necessary.

## How to fix it

If the parameter is always set to a specific boolean value, narrow the by-ref type using a `@param-out` PHPDoc tag:

```diff-php
 <?php declare(strict_types = 1);

+/** @param-out true $flag */
 function setFlag(bool &$flag): void
 {
 	$flag = true;
 }
```

Alternatively, if both `true` and `false` should be possible, ensure both values are actually assigned on different code paths:

```php
<?php declare(strict_types = 1);

function setFlag(bool &$flag, bool $condition): void
{
	if ($condition) {
		$flag = true;
	} else {
		$flag = false;
	}
}
```

Public and protected methods that can be overridden depend on the [`projectType`](/config-reference#projecttype) configuration parameter. With the default `open`, classes outside the analysed paths might override them and assign the other value to the parameter, so they are not reported unless [`checkTooWideParameterOutInProtectedAndPublicMethods`](/config-reference#checktoowideparameteroutinprotectedandpublicmethods) is enabled. With `closed`, PHPStan checks them against all the methods that override them, and reports `bool` only when neither the method nor anything overriding it assigns the other value to the parameter.
