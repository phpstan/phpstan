---
title: Describing Classes
---

The tags on this page go above a class, an interface, a trait, or its members. They describe magic properties and methods, and set rules for how the class can be used and extended.

To describe classes that work with different types, like collections, see [Generics](/writing-php-code/generics). To give a name to a type used in the class, see [Type Aliases](/writing-php-code/type-aliases).

Magic properties
-------------

For custom `__get`/`__set` methods logic, a `@property` PHPDoc tag can be placed above a class. If the property is only supposed to be read or written to, `@property-read`/`@property-write` variants can be used.

```php
/**
 * @property int $foo
 * @property-read string $bar
 * @property-write \stdClass $baz
 */
class Foo { ... }
```

The `@property` tag can also be used to override wrong property type from a parent class.

[Learn more about solving undefined properties »](/blog/solving-phpstan-access-to-undefined-property)

Magic methods
-------------

For custom `__call` methods logic, a `@method` PHPDoc tag can be placed above a class:

```php
/**
 * @method int computeSum(int $a, int $b)
 * @method void doSomething()
 * @method static int staticMethod()
 * @method int doMagic(int $a, int $b = 123)
 */
class Foo { ... }
```

A method can declare its own [type variables](/writing-php-code/generics) in angle brackets after its name:

```php
/**
 * @method T wrap<T>(T $value)
 */
class Foo { ... }
```

Mixins
-------------

When a class delegates unknown method calls and property accesses to a different class using `__call` and `__get`/`__set`, we can describe the relationship using `@mixin` PHPDoc tag:

```php
class A
{
    public function doA(): void
    {
    }
}

/**
 * @mixin A
 */
class B
{
    public function doB(): void
    {
    }

    public function __call($name, $arguments)
    {
        (new A())->$name(...$arguments);
    }
}

$b = new B();
$b->doB();
$b->doA(); // works
```

It also works with [generics](/writing-php-code/generics):

```php
/**
 * @template T
 * @mixin T
 */
class Delegatee
{

    /** @var T */
    private $delegate;

    /**
     * @param T $delegate
     */
    public function __construct($delegate)
    {
        $this->delegate = $delegate;
    }

    public function __call($name, $arguments)
    {
        return $this->delegate->$name(...$arguments);
    }

}

$d = new Delegatee(new \Exception('My message'));
echo $d->getMessage(); // PHPStan knows the method is on Exception
```

Readonly properties
-------------------

PHPStan supports native PHP 8.1 [readonly properties](https://wiki.php.net/rfc/readonly_properties_v2) and validates their correct usage. For older PHP versions, PHPStan also understands the `@readonly` PHPDoc tag to apply similar rules.

```php
class Foo
{
	/** @readonly */
	public string $bar;
}

(new Foo())->bar = 'baz'; // @readonly property Foo::$bar is assigned outside of its declaring class.
```

### Allowing private mutation

If you want a property to be readonly to the outside world but still allow mutations within the declaring class, you can use `@phpstan-allow-private-mutation` together with `@readonly`, or use the combined `@phpstan-readonly-allow-private-mutation` tag:

```php
class Foo
{
	/**
	 * @readonly
	 * @phpstan-allow-private-mutation
	 */
	public int $counter = 0;

	/** @phpstan-readonly-allow-private-mutation */
	public string $name = '';

	public function increment(): void
	{
		$this->counter++; // OK - private mutation is allowed
		$this->name = 'foo'; // OK
	}
}

(new Foo())->counter = 5; // Error: @readonly property Foo::$counter is assigned outside of its declaring class.
```

Immutable classes
-----------------

`@immutable` or `@readonly` on the class can be used to make PHPStan treat every property of that class as being readonly.

```php
/** @immutable */
class Foo
{
	public string $bar;
}

(new Foo())->bar = 'baz'; // @readonly property Foo::$bar is assigned outside of its declaring class.
```

Final classes, methods, properties, and constants
--------------

The `@final` PHPDoc tag marks a class, method, property, or constant as final without using PHP's native `final` keyword. PHPStan will report an error if the declaration is extended or overridden.

```php
/** @final */
class Foo
{
}

class Bar extends Foo // Error: Class Bar extends @final class Foo.
{
}
```

It also works on individual methods, properties, and constants:

```php
class Foo
{
	/** @final */
	public function doFoo(): void
	{
	}
}

class Bar extends Foo
{
	public function doFoo(): void // Error: Method Bar::doFoo() overrides @final method Foo::doFoo().
	{
	}
}
```

Sealed classes
--------------

<div class="text-xs inline-block border border-green-600 text-green-800 bg-green-100 rounded px-1 mb-4">Available in PHPStan 2.1.18</div>

`@phpstan-sealed` on the class or the interface restricts the list of classes or interfaces which can extend or implement it.

```php
/** @phpstan-sealed FooClass|BarClass */
class BaseClass {}
class FooClass extends BaseClass {}
class BarClass extends BaseClass {}
class BazClass extends BaseClass {} // Error: Type BazClass is not allowed to be a subtype of BaseClass.
```

Enforcing class inheritance for interfaces and traits
---------------

PHPDoc tag `@phpstan-require-extends` can be put above interfaces and traits. When this interface is implemented or trait is used by a class, this class has to extend a parent declared by this tag.

```php
class Bar
{
}

/**
 * @phpstan-require-extends Bar
 */
interface Foo
{
}

// Error: Interface Foo requires implementing class to extend Bar, but Baz does not.
class Baz implements Foo
{
}

// OK
class Lorem extends Bar  implements Foo
{
}
```

This is useful for solving "Access to an undefined property" error when trying to access a property declared by PHPDoc tag `@property` on an interface on PHP 8.2+. [Learn more »](/blog/solving-phpstan-access-to-undefined-property#making-%40property-phpdoc-above-interfaces-work-on-php-8.2%2B)

Enforcing implementing an interface for traits
---------------

PHPDoc tag `@phpstan-require-implements` can be put above traits. When this trait is used by a class, this class has to implement an interface declared by this tag.

```php
interface Bar
{
}

/**
 * @phpstan-require-implements Bar
 */
trait Foo
{
}

// Error: Trait Foo requires using class to implement Bar, but Baz does not.
class Baz
{
	use Foo;
}

// OK
class Lorem implements Bar
{
	use Foo;
}
```

Consistent constructor
---------------

PHPDoc tag `@phpstan-consistent-constructor` can be put above a class to enforce that all child classes have the same constructor signature. This makes `new static()` calls safe in non-final classes.

```php
/** @phpstan-consistent-constructor */
class Foo
{
	public function __construct(string $name)
	{
	}

	public static function create(string $name): static
	{
		return new static($name); // OK - constructor signature is guaranteed
	}
}

class Bar extends Foo
{
	public function __construct(int $id) // Error: not compatible with Foo::__construct()
	{
	}
}
```

When a class is marked with `@phpstan-consistent-constructor`, the tag also applies transitively to all child classes. The constructor of the marked class must not be private (unless the class is final).

Deprecations
---------------

Use `@deprecated` tag to mark declarations as deprecated:

```php
/** @deprecated Optional description */
class Foo
{
}
```

Install [`phpstan-deprecation-rules`](https://github.com/phpstan/phpstan-deprecation-rules) extension to have usages of deprecated symbols reported.

The `@deprecated` PHPDoc tag is inherited to implicitly mark overridden methods in child classes also as deprecated:

```php
class Foo
{
	/** @deprecated */
	public function doFoo(): void
	{
		// ...
	}
}

class Bar extends Foo
{
	public function doFoo(): void
	{
		// ...
	}
}

$bar = new Bar();
$bar->doFoo(); // Call to deprecated method doFoo() of class Bar.
```

To break the inheritance chain and un-mark `Bar::doFoo()` as deprecated, use `@not-deprecated` PHPDoc tag:

```php
class Bar extends Foo
{
	/** @not-deprecated */
	public function doFoo(): void
	{
		// ...
	}
}

$bar = new Bar();
$bar->doFoo(); // OK
```

You can also adjust the deprecation information based on e.g. custom attributes. [Learn more »](/developing-extensions/custom-deprecations)

Internal symbols
---------------

<div class="text-xs inline-block border border-green-600 text-green-800 bg-green-100 rounded px-1 mb-4">Available in PHPStan 2.1.13 + Bleeding Edge</div>

Use `@internal` tag to mark declarations as internal:

```php
namespace AwesomeLibrary\Foo;

/** @internal */
class Foo
{
}
```

Usages of class `Foo` outside of top `AwesomeLibrary` namespace will be reported as an error.

The `@internal` tag can be used for classes, interfaces, enums, traits, properties, methods, class constants and functions.
