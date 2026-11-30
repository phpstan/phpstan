---
title: "arrayKey.shadowTemplate"
shortDescription: "Template type declared by an array key in a PHPDoc type shadows a template type from the enclosing function, class, or type."
ignorable: true
---

## Code example

```php
<?php declare(strict_types = 1);

class Foo
{

	/**
	 * @template K of string
	 * @param array<K of 'a'|'b', list<K>> $values
	 */
	public function doFoo(array $values): void
	{
	}

}
```

## Why is it reported?

An array type can declare its own template type in its key, as in `array<K of 'a'|'b', list<K>>` or `array{a: int, ...<K of string, list<K>>}`. The value type can then refer to the specific key being accessed. See [General arrays](/writing-php-code/phpdoc-types#general-arrays) for details.

In the example above, the array key declares a template named `K`, but the method already has a `@template K`. Inside the array type, `K` now refers to the key template, not to the method's template, so it's unclear which one is meant. The same applies when the name collides with a `@template` of the enclosing class, or with a template declared by an enclosing callable or array type.

## How to fix it

Rename the template declared by the array key so it does not collide with templates already in scope:

```diff-php
 /**
  * @template K of string
- * @param array<K of 'a'|'b', list<K>> $values
+ * @param array<TKey of 'a'|'b', list<TKey>> $values
  */
 public function doFoo(array $values): void
 {
 }
```

If the array is supposed to use the enclosing template instead of declaring a new one, drop the `of` bound from the key. A key without `of`, such as `array<K, list<K>>`, refers to the existing template:

```diff-php
 /**
  * @template K of string
- * @param array<K of 'a'|'b', list<K>> $values
+ * @param array<K, list<K>> $values
  */
 public function doFoo(array $values): void
 {
 }
```
