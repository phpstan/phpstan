---
title: "typeAlias.importedTemplateType"
shortDescription: "Imported type alias refers to a template type of the class it is imported from."
ignorable: true
---

## Code example

```php
<?php declare(strict_types = 1);

/**
 * @template T of object
 * @phpstan-type TList list<T>
 */
class Collection
{
}

/**
 * @phpstan-import-type TList from Collection
 */
class Importer
{
}
```

## Why is it reported?

A type alias defined with `@phpstan-type` can refer to template types of its class. When such an alias is imported into another class with `@phpstan-import-type`, the template type has no concrete value there, because the importing class does not know which `Collection<...>` is meant. The template is replaced with its bound instead. In the example above, `TList` becomes `list<object>` in `Importer`, which is probably not what was intended.

This rule is currently available in [bleeding edge](/blog/what-is-bleeding-edge).

## How to fix it

Write the type with the concrete type in the importing class instead of importing the alias:

```diff-php
 /**
- * @phpstan-import-type TList from Collection
+ * @phpstan-type TList list<Foo>
  */
 class Importer
 {
 }
```

Alternatively, make the alias in the source class independent of its template types, so that it means the same thing everywhere it is imported:

```diff-php
 /**
  * @template T of object
- * @phpstan-type TList list<T>
+ * @phpstan-type TList list<object>
  */
 class Collection
 {
 }
```
