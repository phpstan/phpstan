---
title: Type Aliases
---

A type alias gives a name to a type, so that you don't have to repeat a long [array shape](/writing-php-code/phpdoc-types#array-shapes) or a union everywhere you use it. Type aliases (also known as `typedef`) are a popular feature in other languages like TypeScript or C++.

A [global alias](#global-type-aliases) can be used in the whole project. A [local alias](#local-type-aliases) belongs to a class or a function, and other classes can import it.

Global type aliases
-------------------------

You can define global type aliases in the [configuration file](/config-reference):

```neon
parameters:
	typeAliases:
		Name: 'string'
		NameResolver: 'callable(): string'
		NameOrResolver: 'Name|NameResolver'
```

Then you can use these aliases in your codebase:

```php
/**
 * @param NameOrResolver $arg
 */
function foo($arg)
{
	// $arg is string|(callable(): string)
}
```

<div class="text-xs inline-block border border-green-600 text-green-800 bg-green-100 rounded px-1 mb-4">Available in PHPStan 2.4.0</div>

A type alias can refer to itself, which describes nested data of any depth. The reference has to be inside an array, an iterable, a generic object, an array shape, or a callable:

```neon
parameters:
	typeAliases:
		Json: 'scalar|null|array<Json>'
```

A type alias that refers to itself only through a union, like `IntOrSelf: 'int|IntOrSelf'`, is still rejected as a circular definition.

<div class="text-xs inline-block border border-green-600 text-green-800 bg-green-100 rounded px-1 mb-4">Available in PHPStan 2.4.0</div>

Global type aliases can declare type parameters too. Quote the name of the alias:

```neon
parameters:
	typeAliases:
		'Page<T>': 'array{items: list<T>, total: int}'
```

`Page<Article>` is then `array{items: list<Article>, total: int}`. Bounds and defaults work the same way as in [generic local aliases](#generic-type-aliases).

Local type aliases
-------------------------

You can also define and use local aliases in PHPDocs using the `@phpstan-type` tag above a class. These are scoped to the class that defines them:

```php
/**
 * @phpstan-type UserAddress array{street: string, city: string, zip: string}
 */
class User
{
	/**
	 * @var UserAddress
	 */
	private $address; // is of type array{street: string, city: string, zip: string}
}
```

<div class="text-xs inline-block border border-green-600 text-green-800 bg-green-100 rounded px-1 mb-4">Available in PHPStan 2.4.0</div>

Like global type aliases, a local type alias can refer to itself, directly or through other type aliases:

```php
/**
 * @phpstan-type Selection array<string, true|Selection>
 */
class Query
{
	/**
	 * @param Selection $fields
	 */
	public function select(array $fields): void
	{
		// $fields is e.g. ['id' => true, 'author' => ['name' => true]]
	}
}
```

To use a local type alias elsewhere, you can import it using the `@phpstan-import-type` annotation in another class' PHPDocs:

```php
/**
 * @phpstan-import-type UserAddress from User
 */
class Order
{
	/** @var UserAddress */
	private $deliveryAddress; // is of type array{street: string, city: string, zip: string}
}
```

You can optionally change the name of the imported alias:

```php
/**
 * @phpstan-import-type UserAddress from User as DeliveryAddress
 */
class Order
{
	/** @var DeliveryAddress */
	private $deliveryAddress; // is of type array{street: string, city: string, zip: string}
}
```

Type aliases of functions and methods
-------------------------

<div class="text-xs inline-block border border-green-600 text-green-800 bg-green-100 rounded px-1 mb-4">Available in PHPStan 2.4.0</div>

`@phpstan-type` and `@phpstan-import-type` can also be written above a function or a method. The alias is then available only in that PHPDoc and in the body of the function:

```php
/**
 * @phpstan-type Attributes array{language: string, wrapLines: bool}
 * @param Attributes $attributes
 */
function renderBlock(array $attributes): void
{
	// $attributes is array{language: string, wrapLines: bool}
}
```

Generic type aliases
-------------------------

<div class="text-xs inline-block border border-green-600 text-green-800 bg-green-100 rounded px-1 mb-4">Available in PHPStan 2.4.0</div>

A local type alias can declare type parameters. Like [`@template`](/writing-php-code/generics) type parameters, they can have a bound and a default, and the default can refer to earlier parameters. Pass the type arguments in angle brackets where you use the type alias:

```php
/**
 * @phpstan-type Pair<TFirst, TSecond = TFirst> array{TFirst, TSecond}
 * @phpstan-type Tree<T> array{value: T, children: list<Tree<T>>}
 * @phpstan-type IntBox<T of int> array{value: T}
 */
class Holder
{
	/**
	 * @param Pair<int, string> $a
	 * @param Pair<int> $b
	 * @param Tree<string> $c
	 * @param IntBox<positive-int> $d
	 */
	public function doFoo(array $a, array $b, array $c, array $d): void
	{
		// $a is array{int, string}
		// $b is array{int, int}
		// $c['children'][0]['value'] is string
		// $d is array{value: positive-int}
	}

	/**
	 * @template T
	 * @param Pair<T> $pair
	 * @return T
	 */
	public function first(array $pair)
	{
		return $pair[0];
	}

	public function doBar(): void
	{
		$first = $this->first([1, 2]); // 1|2
	}
}
```

Generic type aliases can be imported with `@phpstan-import-type` too. PHPStan reports the type as unresolvable when it gets the wrong number of type arguments, a type argument outside its parameter's bound, or no type arguments for a type alias whose parameters have no defaults.
