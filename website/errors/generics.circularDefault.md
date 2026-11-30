---
title: "generics.circularDefault"
shortDescription: "Default type of a template type refers back to the template type itself, directly or through other templates."
ignorable: true
---

## Code example

```php
<?php declare(strict_types = 1);

/**
 * @template T = U
 * @template U = T
 */
class Pair
{

}
```

## Why is it reported?

A template type can have a default (`@template T = Default`) that is used when the template is not specified, for example in `@param Pair $pair`. A default may refer to other templates, including ones declared later. In the example above, the default of `T` is `U` and the default of `U` is `T`, so neither default can be resolved to an actual type. The cycle is shown in the error message, for example `T → U → T`.

The same check applies to templates of functions, methods, interfaces, traits, `@method` tags, and generic callable and `Closure` types in PHPDocs.

## How to fix it

Break the cycle by giving at least one of the templates a default that does not depend on the others:

```diff-php
 /**
  * @template T = U
- * @template U = T
+ * @template U = int
  */
 class Pair
 {

 }
```
