---
title: PHPDoc Types
---

A PHPDoc type is what's written in place of `[Type]` in annotations like `@var [Type]` or `@param [Type] $foo`. [Learn more about PHPDoc basics »](/writing-php-code/phpdocs-basics)

<div class="bg-blue-100 border-l-4 border-blue-500 text-blue-700 p-4 mb-4" role="alert">
	
Would you like to use advanced PHPDoc types in 3<sup>rd</sup> party code you have in /vendor? You can! Check out [Stub Files »](/user-guide/stub-files)

</div>

Basic types
-------------------------

* `int`, `integer`
* `string`
* `array-key`
* `bool`, `boolean`
* `true`
* `false`
* `null`
* `float`
* `double`
* `number`
* `numeric`
* `scalar`, `empty-scalar`, `non-empty-scalar`
* `empty`
* `array`, `associative-array`
* `iterable`
* `callable`, `pure-callable`, `pure-Closure`
* `resource`, `closed-resource`, `open-resource`
* `void`
* `object`, `callable-object`, `callable-array`

Mixed
-------------------------

`mixed` type can be used if we don't want to define a more specific type. PHPStan doesn't check anything on the `mixed` type - any property or method can be called on it and it can be passed to any type in a function/method call.

`non-empty-mixed` is a `mixed` that excludes [falsy values](https://www.php.net/manual/en/language.types.boolean.php#language.types.boolean.casting) (`false`, `0`, `0.0`, `''`, `'0'`, `[]`, and `null`).

PHPStan has a concept of implicit and explicit `mixed`. Missing typehint is implicit `mixed` - no type was specified as a parameter type or a return type. Explicit `mixed` is written in the PHPDoc. PHPStan's [rule level 6](/user-guide/rule-levels) isn't satisfied with implicit `mixed`, but an explicit one is sufficient.

[Rule level 9](/user-guide/rule-levels) is stricter about the `mixed` type. The only allowed operation you can do with it is to pass it to another `mixed`.

Classes and interfaces
-------------------------

A fully-qualified name (FQN) like `\Foo\Bar\Baz`, or a relative name like `Baz` resolved based on the current namespace and `use` statements can be used.

`self` refers to the current class and `parent` refers to the parent class, just like in PHP itself.

Trait names cannot be used in PHPDocs, as they [don't work as native PHP typehints](https://3v4l.org/Ifr2J) either.

Integer ranges
-----------------------

* `positive-int`
* `negative-int`
* `non-positive-int`
* `non-negative-int`
* `non-zero-int`
* `int<0, 100>`
* `int<min, 100>`
* `int<50, max>`

Float ranges
-------------------------

* `positive-float`
* `negative-float`
* `non-positive-float`
* `non-negative-float`
* `finite-float`
* `float<0, 1.5>`
* `float<min, 100.0>`
* `float<0.5, max>`

`finite-float` is any float except `INF`, `-INF`, and `NAN`. Bounds of `float<min, max>` are inclusive and can be specified as integer or float literals.

General arrays
-------------------------

* `Type[]`
* `array<Type>`
* `array<int, Type>`
* `non-empty-array<Type>`
* `non-empty-array<int, Type>`
* `array<K of key-of<Config>, Config[K]>` (the key declares a template `K` that the value type can refer to)
* `non-empty-array<K of 'a'|'b', list<K>>`
* `class-string-map<T of Foo, T>` (keys are `class-string<T>`, the bound of `T` is optional and defaults to `object`)

A template declared by the key stands for the specific key being accessed. With `array<K of 'a'|'b', array{a: int, b: string}[K]>`, `$config['a']` is `int` and `$config['b']` is `string`. With `class-string-map<T of Foo, T>`, `$map[Bar::class]` is `Bar`. Iterating over such an array or passing it to `array_*` functions sees the bound instead: `'a'|'b'` keys and `int|string` values. Plain `array<class-string<T>, T>` without `of` does not declare a new template.

Lists
-------------------------

* `list<Type>`
* `non-empty-list<Type>`

Lists are arrays with sequential integer keys starting at 0.

Key and value types of arrays and iterables
-------------------------

* `key-of<Type::ARRAY_CONST>`
* `value-of<Type::ARRAY_CONST>`

```php
class Foo {
   public const WHEELER = [
      'car' => 4,
      'bike' => 2,
   ];
}

/**
 * @param key-of<Foo::WHEELER> $type
 * @param value-of<Foo::WHEELER> $wheels
 */
function repair(string $type, int $wheels): void
{
    // $type is 'bike'|'car'
    // $wheels is 2|4
}
```

Additionally `value-of<BackedEnum>` is supported:

```php
enum Suit: string
{
    case Hearts = 'H';
    case Spades = 'S';
}

/**
 * @param array<value-of<Suit>, int> $count
 */
function foo(array $count): void
{
    // $count is array<'H'|'S', int>
}
```

Iterables
-------------------------

* `iterable<ValueType>`
* `iterable<KeyType, ValueType>`
* `Collection<Type>`
* `Collection<int, Type>`
* `Collection|Type[]`

These notations specify the iterable key and value types in a foreach statement.

These iterable rules are applied only when the `Collection` type isn't generic. When it's generic, [generics rules](/blog/generics-in-php-using-phpdocs) for class-level type variables are applied.

If PHPStan encounters `Collection|Foo[]`, two possible paths are taken:

1) `Collection` implements `Traversable` so `Collection|Foo[]` is interpreted as a `Collection` object that iterates over `Foo`. The array part isn't applied.
2) `Collection` does not implement `Traversable` so `Collection|Foo[]` is interpreted as a `Collection` object or an array of `Foo` objects.

If `Collection|Foo[]` means "`Collection` or array" in your case even if `Collection` implements `Traversable`, you need to disambiguate the type by using `Collection|array<Foo>` instead.

Union types
-------------------------

Written as `Type1|Type2`. [Read more about union types here »](/blog/union-types-vs-intersection-types)

Intersection types
-------------------------

Written as `Type1&Type2`. [Read more about intersection types here »](/blog/union-types-vs-intersection-types)

Parentheses
-------------------------

Parentheses can be used to disambiguate types: `(Type1&Type2)|Type3`

static and $this
-------------------------

To denote that a method returns the same type it's called on, use `@return static` or `@return $this`.

This is useful if we want to tell that a method from a parent class will return an object of the child class when the parent class is extended ([see example](/r/5f856517-5303-4237-95de-2bfa5bc4b9de)).

A narrower `@return $this` instead of `@return static` can also be used, and PHPStan will check if you're really returning the same object instance and not just an object of the child class.

When used inside a [generic](/blog/generics-in-php-using-phpdocs) class, `static<T>` can be used to specify type arguments for the returned `static` type:

```php
/**
 * @template T
 */
class Collection
{
	/**
	 * @param T $item
	 * @return static<T>
	 */
	public function add($item): static
	{
		// ...
	}
}
```

Generics
-------------------------

When a class or function is [generic](/blog/generics-in-php-using-phpdocs), you specify its type arguments in angle brackets: `Collection<int>`, `Map<string, User>`. These types flow through the analysis and PHPStan verifies they are used consistently.

Generic type syntax:

* `Collection<Type>` — a generic class with a single type argument
* `Map<string, Type>` — a generic class with multiple type arguments
* `Collection<covariant Type>` — [call-site covariance](/blog/guide-to-call-site-generic-variance) (accepts subtypes)
* `Collection<contravariant Type>` — call-site contravariance (accepts supertypes)
* `Collection<*>` — [star projection](/blog/guide-to-call-site-generic-variance#star-projections) (any type argument, both read and write restricted)

Many built-in PHP classes like `ArrayIterator`, `SplObjectStorage`, `ReflectionClass`, `WeakMap`, and others are made generic through PHPStan's [stub files](https://github.com/phpstan/phpstan-src/tree/2.2.x/stubs). For example, `ReflectionClass<Foo>` knows it reflects the `Foo` class and `ReflectionClass::newInstance()` returns `Foo`.

See also [Generics By Examples »](/blog/generics-by-examples).

Conditional return types
-------------------------

A simpler alternative to generics if you just want to infer the return type based on if-else logic.


```php
/**
 * @return ($size is positive-int ? non-empty-array : array)
 */
function fillArray(int $size): array
{
	...
}
```

The condition can also be negated with `is not`:

```php
/**
 * @return ($value is not null ? string : never)
 */
function stringify(mixed $value): string
{
	...
}
```

It can be combined with generics as well in both the condition and the if-else types:

```php
/**
 * @template T of int|array<int>
 * @param T $id
 * @return (T is int ? static : array<static>)
 */
public function fetch(int|array $id)
{
	...
}
```

Utility types for generics
-------------------------

`template-type` can be used to [get `@template` type from a passed object argument](/r/ceb59974-0a7c-492a-867a-5d5b7c30e52f). Related discussion [here](https://github.com/phpstan/phpstan/discussions/9053).

`new` can be used to [create an object type from a class-string type](/r/a01e1e49-6f05-43a8-aac7-aded770cd88a).


class-string
-------------------------

`class-string` type can be used wherever a valid class name string is expected. [Generic](/blog/generics-in-php-using-phpdocs) variant `class-string<T>` also works, or you can use `class-string<Foo>` to only accept valid class names that are subtypes of Foo.

`interface-string` and `trait-string` are aliases for `class-string`. The generic variant `interface-string<T>` also works.

`enum-string` accepts class name strings of enums (equivalent to `class-string<UnitEnum>`). The generic variant `enum-string<T>` further narrows the accepted enum type.

```php
/**
 * @param class-string $className
 */
function foo(string $className): void { ... }
```

Both literal strings with valid class names (`'stdClass'`) and `class` constants (`\stdClass::class`) are accepted as `class-string` arguments.

If you have a general `string` and want to pass it as a `class-string` argument, you need to make sure the string contains a valid class name:

```php
function bar(string $name): void
{
    if (class_exists($name)) { // or interface_exists()
        // $name is class-string here
        foo($name);
    }
}
```

Other advanced string types
-------------------------

`callable-string` is a string that PHP considers a valid [`callable`](https://www.php.net/manual/en/language.types.callable.php).

`numeric-string` is a string that would pass an [`is_numeric()`](https://www.php.net/manual/en/function.is-numeric.php) check.

`non-empty-string` is any string except `''`. It does _not_ mean "empty" in the weird sense used by [`empty()`](https://www.php.net/manual/en/function.empty.php).

`non-falsy-string` (also known as `truthy-string`) is any string that is true after casting to boolean.

Security-focused `literal-string` is inspired by the [`is_literal()` RFC](https://wiki.php.net/rfc/is_literal). In short, it means a string that is either written by a developer or composed only of developer-written strings.

`lowercase-string` accepts strings where `strtolower($string) === $string` is true.

`uppercase-string` accepts strings where `strtoupper($string) === $string` is true.

`decimal-int-string` accepts strings that contain a decimal integer representation and are cast to an integer when used as an array key (e.g. `'0'`, `'123'`, `'-1'`).

`non-decimal-int-string` accepts strings that are not decimal integers and stay as strings when used as an array key (e.g. `'+1'`, `'00'`, `'1.2'`, `'foo'`).

You can narrow a `string` to these types yourself by checking whether it survives an `int` round-trip:

```php
if ((string) (int) $x === $x) {
    // $x is decimal-int-string
} else {
    // $x is non-decimal-int-string
}
```

Combined string types are also supported: `non-empty-lowercase-string`, `non-empty-uppercase-string`, and `non-empty-literal-string`.

Global type aliases
-------------------------

Type aliases (also known as `typedef`) are a popular feature in other languages like TypeScript or C++. Defining type aliases will allow you to reference complex types in your PHPDocs by their alias.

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

<div class="text-xs inline-block border border-green-600 text-green-600 bg-green-100 rounded px-1 mb-4">Available in PHPStan 2.4.0</div>

A type alias can refer to itself, which describes nested data of any depth. The reference has to be inside an array, an iterable, a generic object, an array shape, or a callable:

```neon
parameters:
	typeAliases:
		Json: 'scalar|null|array<Json>'
```

A type alias that refers to itself only through a union, like `IntOrSelf: 'int|IntOrSelf'`, is still rejected as a circular definition.

Local type aliases
-------------------------

You can also define and use local aliases in PHPDocs using the `@phpstan-type` annotation. These are scoped to the class that defines them:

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

<div class="text-xs inline-block border border-green-600 text-green-600 bg-green-100 rounded px-1 mb-4">Available in PHPStan 2.4.0</div>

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

<div class="text-xs inline-block border border-green-600 text-green-600 bg-green-100 rounded px-1 mb-4">Available in PHPStan 2.4.0</div>

A local type alias can declare type parameters. Like [`@template`](/blog/generics-in-php-using-phpdocs) type parameters, they can have a bound and a default, and the default can refer to earlier parameters. Pass the type arguments in angle brackets where you use the type alias:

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

Array shapes
-------------------------

This feature enables usage of strong types in codebases where arrays of various specific shapes are passed around functions and methods. PHPStan checks that the values in specified keys have the correct types:

* `array{'foo': int, "bar": string}`
* `array{'foo': int, "bar"?: string}` (key `bar` is optional in the array)
* `array{int, int}` (keys are `0` and `1`, also known as a tuple)
* `array{0: int, 1?: int}` (key `1` is optional in the array)
* `array{foo: int, bar: string}` (quotes around array keys for simple strings aren't necessary)
* `array{Foo::BAR: int}` (class constant as a key)
* `array{Foo::class: int}` (`class` constant as a key)

This is different from [general arrays](#general-arrays) that mandate that all the keys and values must be of a specific homogeneous type. Array shapes allow each key and value to be different.

The `list`, `non-empty-list`, and `non-empty-array` keywords can also be used with shape syntax:

* `list{int, string}` (equivalent to `array{0: int, 1: string}`)
* `non-empty-list{int, string}`
* `non-empty-array{foo: int, bar: string}`

Array shapes are sealed by default, meaning they do not allow extra keys. To make them unsealed, add the `...` syntax as the last element:

* `array{foo: int, ...}` (bare `...` allows any extra keys, shorthand for `...<array-key, mixed>`)
* `array{foo: int, ...<string, int>}` (constrain the extra keys' key and value types)
* `array{foo: int, ...<Bar>}` (a single type inside `...<>` is the value type, the key is implied to be `array-key`)
* `list{int, string, ...<int>}` (lists only allow a single value type after the listed keys, the key is always `int`)
* `array{a: int, ...<K of key-of<Config>, Config[K]>}` (the extra key declares a template `K` that the value type can refer to, [same as in general arrays](#general-arrays))

Read more about unsealed array shapes in [a dedicated article](/blog/phpstan-2-2-unsealed-array-shapes-safer-array-keys).

Object shapes
-------------------------

This feature is inspired by array shapes but represents objects with public properties with specified types:

* `object{'foo': int, "bar": string}`
* `object{'foo': int, "bar"?: string}` (property `bar` is optional in the object)
* `object{foo: int, bar?: string}` (quotes around property names aren't necessary)

Object shape properties are read-only. You can intersect the object shape with another class to make them writable:

* `object{foo: int, bar?: string}&\stdClass`

Literals and constants
-------------------------

PHPStan allows specifying scalar values as types in PHPDocs:

* `234` (integers)
* `1.0` (floats)
* `'foo'|'bar'` (strings; types can be combined with others)

Constant enumerations are also supported:

* `Foo::SOME_CONSTANT`
* `Foo::SOME_CONSTANT|Bar::OTHER_CONSTANT`
* `self::SOME_*` (all constants on `self` that start with `SOME_`)
* `Foo::*` (all constants on `Foo`)
* `Foo::FOO_*BAR` (constants matching a prefix and suffix pattern)
* `Foo::*FOO*` (constants containing a substring)
* `self::*BAR` (constants ending with a suffix)

Global constants
-------------------------

Constants are supported as long as they don't contain lowercase letters and a class with the same name doesn't exist:

* `SOME_CONSTANT`
* `SOME_CONSTANT|OTHER_CONSTANT`

Callables
-------------------------

The `callable` typehint has been in PHP for a long time. But it doesn't allow enforcing specific callback signatures. However, PHPStan allows to enforce specific signatures in PHPDocs:

* `callable(int, int): string` (accepts two integers, returns a string)
* `callable(int, int=): string` (second parameter is optional)
* `callable(int $foo, string $bar): void` (accepts an integer and a string, doesn't return anything; parameter names are optional and insignificant)
* `callable(string &$bar): mixed` (accepts a string parameter passed by reference, returns `mixed`)
* `callable(float ...$floats): (int|null)` (accepts multiple variadic float arguments, returns integer or null)
* `callable(float...): (int|null)` (accepts multiple variadic float arguments, returns integer or null)
* `\Closure(int, int): string` (narrower `Closure` type can also be used instead of `callable`)
* `pure-callable(int, int): string` (callable that doesn't have any side effects when called)
* `pure-Closure(int, int): string` (Closure that doesn't have any side effects when called)
* `static-closure(int, int): string` (Closure that isn't bound to any `$this`)
* `static-pure-closure(int, int): string` (Closure that is both static and pure)
* `Closure<T>(T, int): T` (generic closure with a template type parameter)
* `Closure<T of Foo>(T): T` (generic closure with a bounded template type parameter)

Parameter types and return type are required. Use `mixed` if you don't want to use a more specific type.

Aside from describing callable signatures PHPStan also supports declaring whether the callable is [executed immediately or saved for later](/writing-php-code/phpdocs-basics#callables) when passed into a function or a method.

PHPStan also supports [changing the meaning of `$this`](/writing-php-code/phpdocs-basics#callables) inside a closure with a `@param-closure-this` PHPDoc tag or with an [extension](/developing-extensions/closure-extensions#parameter-closure-this).

Bottom type
-------------------------

All of these names are equivalent:

* `never`
* `noreturn`
* `never-return`
* `never-returns`
* `no-return`

Marking a function or a method as `@return never` tells PHPStan the function always throws an exception, or contains a way to end the script execution, like `die()` or `exit()`. This is useful when [solving undefined variables](/writing-php-code/solving-undefined-variables).

Integer masks
-------------------------

Some functions accept a bitmask composed by `|`-ing different integer values. `0` is always part of the possible values. Some examples:

* `int-mask<1, 2, 4>` (accepts values that can be composed using `|` from the given integers, and 0)
* `int-mask-of<1|2|4>` (the same as above, but written as a union)
* `int-mask-of<Foo::INT_*>` (accepts values from all constants on `Foo` that start with `INT_`)

Offset access
-------------------------

You can access a value type of a specific array key:

```php
/**
 * @phpstan-type MyArray array{foo: int, bar: string}
 */
class HelloWorld
{

	/** @return MyArray['bar'] */
	public function getBar()
	{
		// this needs to return a string...
	}
}
```

This feature shines when combined with generics. It allows to represent key-value pairs backed by an array:

```php
/**
 * @template T of array<string, mixed>
 */
trait AttributeTrait
{
	/** @var T */
	private array $attributes;

	/**
	 * @template K of key-of<T>
	 * @param K $key
	 * @param T[K] $val
	 */
	public function setAttribute(string $key, $val): void
	{
		// ...
	}

	/**
	 * @template K of key-of<T>
	 * @param K $key
	 * @return T[K]|null
	 */
	public function getAttribute(string $key)
	{
		return $this->attributes[$key] ?? null;
	}
}

class Foo {

	/** @use AttributeTrait<array{foo?: string, bar?: 5|6|7, baz?: bool}> */
	use AttributeTrait;

}
```

When we try to use class `Foo` in practice, PHPStan reports expected type errors:

```php
$f = new Foo;
$f->setAttribute('bar', 5); // OK, bar can be 5
$f->setAttribute('foo', 3); // error, foo cannot be 3
$f->getAttribute('unknown'); // error, unknown key
```
