---
title: "generics.circularBound"
shortDescription: "Bound of a template type refers back to the template type itself, directly or through other templates."
ignorable: true
---

## Code example

```php
<?php declare(strict_types = 1);

/**
 * @template A of B
 * @template B of A
 */
class Pair
{

}
```

## Why is it reported?

The bound of a template type (`@template T of Bound`) restricts which types the template can be replaced with. In the example above, the bound of `A` is `B` and the bound of `B` is `A`, so neither bound can be resolved to an actual type. The cycle is shown in the error message, for example `A → B → A`. A template bounded by itself, like `@template T of T`, is circular too.

The same check applies to templates of functions, methods, interfaces, traits, `@method` tags, and generic callable and `Closure` types in PHPDocs, for example `callable<A of B, B of A>(A): B`.

## How to fix it

Break the cycle by giving at least one of the templates a bound that does not depend on the others:

```diff-php
 /**
- * @template A of B
+ * @template A of object
  * @template B of A
  */
 class Pair
 {

 }
```

If the bound is not needed, remove it:

```diff-php
 /**
- * @template A of B
- * @template B of A
+ * @template A
+ * @template B of A
  */
 class Pair
 {

 }
```

Learn more about template types in [Generics in PHP using PHPDocs](/blog/generics-in-php-using-phpdocs).
