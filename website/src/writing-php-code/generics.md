---
title: Generics
searchKeywords:
  - template
  - extends
  - generator
---

Generics allow you to write type-safe code that works with different types without losing type information. A `Collection` class can hold anything, but `Collection<Dog>` only holds dogs, and PHPStan knows that you get a `Dog` out of it.

This page is a reference of everything PHPStan supports. If you're new to generics, start with one of these articles:

* [Generics in PHP using PHPDocs](/blog/generics-in-php-using-phpdocs) explains why they exist and how they work.
* [Generics By Examples](/blog/generics-by-examples) shows how to write the most common signatures.

Defining type variables
-------------------------

`@template` defines a type variable (also called a generic parameter) on a class, interface, trait, function, or method:

```php
/**
 * @template T
 */
class Collection
{
}

/**
 * @template T
 * @param T $value
 * @return T
 */
function identity(mixed $value): mixed
{
	return $value;
}
```

You can constrain the type variable with an upper bound using `of`:

```php
/**
 * @template T of Animal
 * @param T $animal
 * @return T
 */
function feed(Animal $animal): Animal { ... }
```

You can also provide a default type using `=`. When type arguments have defaults, they don't have to be specified when using the generic class:

```php
/**
 * @template T = string
 * @template U = int
 */
class Pair {}
```

With the class above, these are all valid:

- `Pair` — both `T` and `U` use their defaults (`string` and `int`)
- `Pair<bool>` — `T` is `bool`, `U` uses its default (`int`)
- `Pair<bool, float>` — both `T` and `U` are specified explicitly

Defaults can be combined with upper bounds: `@template T of object = stdClass`.

The template type name must not conflict with an existing class name. If you have a class named `T` in your codebase, use a different name like `TValue` for the template type.

Using generic types
-------------------------

When a class is generic, you specify its type arguments in angle brackets: `Collection<int>`, `Map<string, User>`. These types flow through the analysis and PHPStan verifies they are used consistently.

```php
/**
 * @param Collection<Dog> $dogs
 */
function walk(Collection $dogs): void { ... }
```

For functions and methods, PHPStan infers the type arguments from the values you pass. `identity(5)` returns `5`.

Generic type syntax:

* `Collection<Type>` — a generic class with a single type argument
* `Map<string, Type>` — a generic class with multiple type arguments
* `Collection<covariant Type>` — [call-site covariance](/blog/guide-to-call-site-generic-variance) (accepts subtypes)
* `Collection<contravariant Type>` — call-site contravariance (accepts supertypes)
* `Collection<*>` — [star projection](/blog/guide-to-call-site-generic-variance#star-projections) (any type argument, both read and write restricted)

Many built-in PHP classes like `ArrayIterator`, `SplObjectStorage`, `ReflectionClass`, `WeakMap`, and others are made generic through PHPStan's [stub files](https://github.com/phpstan/phpstan-src/tree/__BRANCH__/stubs). For example, `ReflectionClass<Foo>` knows it reflects the `Foo` class and `ReflectionClass::newInstance()` returns `Foo`.

Specifying types for parent classes and interfaces
-------------------------

`@extends` specifies template types when extending a generic class, `@implements` when implementing a generic interface, and `@use` when using a generic trait:

```php
/**
 * @extends Collection<Dog>
 * @implements IteratorAggregate<int, Dog>
 */
class DogShelter extends Collection implements IteratorAggregate
{
	// ...
}

/**
 * @template T
 * @extends Collection<T>
 */
class FilteredCollection extends Collection
{
}
```

While `@extends` and `@implements` belong above the class, `@use` has to be written above the `use` statement inside the class body:

```php
/**
 * @template T
 */
trait CollectionTrait
{
	/** @param T $item */
	public function add($item): void { ... }
}

class DogShelter
{
	/** @use CollectionTrait<Dog> */
	use CollectionTrait;
}
```

You must specify all declared type arguments. Omitting them or providing the wrong number results in an error. The type arguments must also respect any upper bounds declared with `of` on the parent's `@template`.

Variance
-------------------------

`@template-covariant` marks a type variable as [covariant](/blog/whats-up-with-template-covariant), meaning `Collection<Cat>` can be passed where `Collection<Animal>` is expected. The trade-off is that the type variable cannot appear in parameter positions (input):

```php
/**
 * @template-covariant T
 */
interface ReadonlyCollection
{
	/** @return T */
	public function get(int $index): mixed;
}
```

`@template-contravariant` marks a type variable as [contravariant](https://jiripudil.cz/blog/contravariant-template-types), meaning `Comparator<Animal>` can be passed where `Comparator<Cat>` is expected. The type variable cannot appear in return positions (output).

You can also use [call-site variance](/blog/guide-to-call-site-generic-variance) to apply covariance or contravariance at the point of use instead of the declaration, and star projections (`Collection<*>`) when you don't care about the type argument at all.

Returning static
-------------------------

Inside a generic class, `static<T>` specifies type arguments for the returned `static` type:

```php
/**
 * @template T
 */
class Collection
{
	/**
	 * @template TNew
	 * @param callable(T): TNew $callback
	 * @return static<TNew>
	 */
	public function map(callable $callback): static
	{
		// ...
	}
}
```

If a method changes the type arguments of the object it's called on, describe it with [`@phpstan-self-out`](/writing-php-code/describing-functions#change-type-of-current-object-after-calling-a-method).

Iterators and generators
-------------------------

`Traversable`, `Iterator`, and `IteratorAggregate` accept the types of values, or of keys and values:

* `Iterator<Value>`
* `Iterator<Key, Value>`

You can also send values to a [Generator](https://www.php.net/manual/en/language.generators.overview.php) and return a value from it, so it has four type arguments. With one or two of them, the rest is `mixed`:

* `Generator<Value>`
* `Generator<Key, Value>`
* `Generator<Key, Value, Send, Return>`

```php
/**
 * @return Generator<int, string, bool, float>
 */
function doFoo(): Generator
{
	$sent = yield 1 => 'foo'; // $sent is bool

	return 1.5;
}

$generator = doFoo();
$generator->current(); // string
$generator->send(true); // accepts only bool
$generator->getReturn(); // float
```

Utility types
-------------------------

`template-type` reads a type argument of an object. It needs the type of the object, the generic class, and the name of the type variable:

```php
/**
 * @template T of object
 */
interface Repository
{
}

/**
 * @template TRepository of Repository<*>
 * @param TRepository $repository
 * @return template-type<TRepository, Repository, 'T'>
 */
function findFirst(Repository $repository) { ... }

/** @param Repository<Article> $articles */
function doFoo(Repository $articles): void
{
	findFirst($articles); // Article
}
```

`new` creates an object type from a class name. If you just want to accept a class name and return its instance, [`class-string<T>`](/writing-php-code/phpdoc-types#class-string) is enough. `new` is useful when the class name comes from somewhere else, like a constant with a map of classes:

```php
class ContentTypes
{
	public const MAP = [
		'article' => Article::class,
		'page' => Page::class,
	];
}

/**
 * @template K of key-of<ContentTypes::MAP>
 * @param K $type
 * @return new<ContentTypes::MAP[K]>
 */
function create(string $type) { ... }

create('article'); // Article
create('page'); // Page
```

[`key-of` and `value-of`](/writing-php-code/phpdoc-types#key-and-value-types-of-arrays-and-iterables) and [offset access](/writing-php-code/phpdoc-types#offset-access) also work with type variables.

Alternative tag names
-------------------------

`@template-extends`, `@template-implements`, and `@template-use` are aliases of `@extends`, `@implements`, and `@use`. They behave exactly the same, so you only need them if you also want another tool that expects these names to understand your code:

```php
/**
 * @template-extends Collection<Dog>
 * @template-implements IteratorAggregate<int, Dog>
 */
class DogShelter extends Collection implements IteratorAggregate
{
	// ...
}
```
