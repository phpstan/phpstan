---
title: "phpDoc.parseError"
shortDescription: "PHPDoc tag contains a value that could not be parsed."
ignorable: true
---

## Code example

```php
<?php declare(strict_types = 1);

/**
 * @param int|& $value
 */
function doFoo($value): void
{
}
```

## Why is it reported?

The PHPDoc tag contains a value that could not be parsed. In the example above, the `@param` tag has an invalid type `int|&` -- the `&` is not a valid type and cannot appear after the union operator `|`.

## How to fix it

Fix the PHPDoc syntax:

```diff-php
 <?php declare(strict_types = 1);

 /**
- * @param int|& $value
+ * @param int $value
  */
-function doFoo($value): void
+function doFoo(int $value): void
 {
 }
```

### PHPMD `@SuppressWarnings` annotations

If PHPStan reports a parse error for a PHPMD annotation containing an unquoted rule name with a dot, quote the rule name. This keeps the PHPMD suppression in place without ignoring the PHPStan diagnostic:

```diff-php
- * @SuppressWarnings(PHPMD.BooleanArgumentFlag)
+ * @SuppressWarnings("PHPMD.BooleanArgumentFlag")
```

An inline `@phpstan-ignore` only applies to the line PHPStan reports. Adding it elsewhere in the docblock or on the declaration does not suppress an error reported on the annotation line. If you cannot edit the annotation, use an [`ignoreErrors` entry narrowed by identifier, message and path](/user-guide/ignoring-errors#ignoring-in-configuration-file) rather than ignoring all PHPDoc parse errors.
