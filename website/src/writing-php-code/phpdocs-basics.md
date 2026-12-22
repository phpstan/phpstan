---
title: PHPDocs Basics
---

PHPDocs are a big part of what makes PHPStan work. PHP in its most recent versions can express a lot of things in the native typehints, but it still leaves a lot of room for PHPDocs to augment the information.

Valid PHPDocs start with `/**`. Variants starting only with `/*` or line comments `//` are not considered PHPDocs. [^phpdocs]

[^phpdocs]: Only the `/**` style comments are supported because they're represented [with different tokens](https://www.php.net/manual/en/tokens.php) (`T_DOC_COMMENT`) by the PHP parser and only this token type is supposed to represent a PHPDoc.

A PHPDoc consists of tags like `@param`, and most tags contain a type. See [PHPDoc Types](/writing-php-code/phpdoc-types) for all the types you can use.

<div class="bg-blue-100 border-l-4 border-blue-500 text-blue-700 p-4 mb-4" role="alert">

Would you like to fix incorrect PHPDocs in 3<sup>rd</sup> party code you have in /vendor? You can! Check out [Stub Files »](/user-guide/stub-files)

</div>

All supported tags
----------

This page covers `@param`, `@return`, and `@var`, which are the tags you'll use the most. The other tags are described on their own pages:

| Tag | What it's for |
|---|---|
| [`@throws`](/writing-php-code/describing-functions#exceptions) | Exceptions thrown by a function |
| [`@param-out`](/writing-php-code/describing-functions#setting-parameter-type-passed-by-reference) | Type of a by-reference parameter after the call |
| [`@param-immediately-invoked-callable`, `@param-later-invoked-callable`](/writing-php-code/describing-functions#callables) | When a callback is called |
| [`@param-closure-this`](/writing-php-code/describing-functions#callables) | What `$this` is inside a closure |
| [`@phpstan-self-out`](/writing-php-code/describing-functions#change-type-of-current-object-after-calling-a-method) | Type of the object after calling a method |
| [`@phpstan-pure`, `@phpstan-impure`](/writing-php-code/describing-functions#impure-functions) | Whether a function has side effects |
| [`@pure-unless-callable-is-impure`, `@pure-unless-parameter-passed`](/writing-php-code/describing-functions#conditionally-pure-functions) | Side effects that depend on the arguments |
| [`@no-named-arguments`](/writing-php-code/describing-functions#no-named-arguments) | Forbids calls with named arguments |
| [`@phpstan-assert`, `@phpstan-assert-if-true`, `@phpstan-assert-if-false`](/writing-php-code/narrowing-types#custom-type-checking-functions-and-methods) | Functions that check types |
| [`@property`, `@property-read`, `@property-write`](/writing-php-code/describing-classes#magic-properties) | Magic properties |
| [`@method`](/writing-php-code/describing-classes#magic-methods) | Magic methods |
| [`@mixin`](/writing-php-code/describing-classes#mixins) | Delegating to another class |
| [`@readonly`](/writing-php-code/describing-classes#readonly-properties), [`@immutable`](/writing-php-code/describing-classes#immutable-classes) | Properties that can't change |
| [`@final`](/writing-php-code/describing-classes#final-classes%2C-methods%2C-properties%2C-and-constants), [`@phpstan-sealed`](/writing-php-code/describing-classes#sealed-classes) | Who can extend a class |
| [`@phpstan-require-extends`](/writing-php-code/describing-classes#enforcing-class-inheritance-for-interfaces-and-traits), [`@phpstan-require-implements`](/writing-php-code/describing-classes#enforcing-implementing-an-interface-for-traits) | Who can use an interface or a trait |
| [`@phpstan-consistent-constructor`](/writing-php-code/describing-classes#consistent-constructor) | Safe `new static()` |
| [`@deprecated`, `@not-deprecated`](/writing-php-code/describing-classes#deprecations) | Deprecated code |
| [`@internal`](/writing-php-code/describing-classes#internal-symbols) | Code only for internal use |
| [`@template`, `@extends`, `@implements`, `@use`](/writing-php-code/generics) | Generics |
| [`@phpstan-type`, `@phpstan-import-type`](/writing-php-code/type-aliases) | Type aliases |
| [`@phpstan-ignore`](/user-guide/ignoring-errors) | Ignoring errors |

Methods and functions
----------

This is how a valid PHPDoc above a function or a method can look like:

```php
/**
 * @param Foo $param
 * @return Bar
 */
function foo($param) { ... }
```

For parameters with a variable number of arguments, see [variadic functions](/writing-php-code/describing-functions#variadic-functions).

Properties
----------

PHPDocs can be written above class properties to denote their type:

```php
/**
 * @var Foo
 */
private $bar;
```

The type of a promoted property can be written either as `@param` above the constructor, or as `@var` above the property itself:

```php
class Order
{
	/**
	 * @param list<Item> $items
	 */
	public function __construct(
		private array $items,
		/** @var non-empty-string */
		private string $number,
	) {
	}
}
```

Inline @var
------------

Casting a type using an inline `@var` PHPDocs should be used only as a last resort. It can be used in a variable assignment like this:

```php
/** @var Foo $foo */
$foo = createFoo();
```

If the comment is right above the assignment, the name of the variable can be left out. You can also use `@var` above `foreach`, and list several variables at once:

```php
/** @var Article $article */
foreach ($articles as $article) {
	// ...
}

/**
 * @var int $id
 * @var string $name
 */
[$id, $name] = $row;
```

This is usually done if the symbol on the right side of the `=` operator has a wrong type, or isn't specific enough. Usage of inline `@var` is problematic for a couple of reasons:

1) Because it might be used to correct wrong type information of the called symbol, PHPStan always trusts it. But if there's a mistake in this annotation, the analysis of the code below might be wrong.
2) The inline `@var` needs to be repeated above all usages of the symbol which leads to repetition in the codebase.

Instead, the type should be fixed at its source. If the called symbol comes from 3rd party code, you can correct it using a [stub file](/user-guide/stub-files). If the return type differs in each call based on the passed arguments, you can use [generics](/writing-php-code/generics), or write a [dynamic return type extension](/developing-extensions/dynamic-return-type-extensions) instead.

If you really need to use an inline `@var`, consider an alternative - an `assert()` call, which can throw an exception at runtime, so the code execution doesn't continue if the requirements aren't met.

```php
$foo = createFoo();
assert($foo instanceof Foo);
```

Combining PHPDoc types with native typehints
-------------

PHPDocs can also complement native typehints with additional information. The most common use-case is telling PHPStan what's in an array:

```php
/**
 * @param User[] $users
 */
function foo(array $users) { ... }
```

You can also use an alternative `array<User>` syntax, or even specify the key type:

```php
/**
 * @param array<int, User> $users
 */
function foo(array $users) { ... }
```

More about this in [PHPDoc Types > Iterables](/writing-php-code/phpdoc-types#iterables).

Using `@return static` along with the `self` native typehint means that the method returns a child class ([see example](/r/5f856517-5303-4237-95de-2bfa5bc4b9de)):

```php
/**
 * @return static
 */
public function returnStatic(): self
{
    return $this;
}
```

A narrower `@return $this` instead of `@return static` can also be used, and PHPStan will check if you're really returning the same object instance and not just the child class.

Inheriting PHPDocs
-------------

You don't have to repeat PHPDocs when you override a method or implement an interface. If the child method has no PHPDoc, PHPStan uses the one from the parent:

```php
interface ArticleRepository
{
	/**
	 * @param list<int> $ids
	 * @return array<int, Article>
	 */
	public function findByIds(array $ids): array;
}

class DatabaseArticleRepository implements ArticleRepository
{
	public function findByIds(array $articleIds): array
	{
		// $articleIds is list<int>
		// the method has to return array<int, Article>
	}
}
```

Parameters are matched by their position, so it's okay to rename them.

If the child method has a PHPDoc, only the `@param` and `@return` tags it contains are replaced. The others are still inherited:

```php
class CachedArticleRepository implements ArticleRepository
{
	/**
	 * @return non-empty-array<int, Article>
	 */
	public function findByIds(array $ids): array
	{
		// $ids is still list<int>
	}
}
```

You don't need to write `{@inheritDoc}`, PHPStan doesn't give it any special meaning.

If the parent class is [generic](/writing-php-code/generics), inherited PHPDocs use the types from the child's `@extends` or `@implements` tag.

Prefixed tags
---------------

Tags that contain a type can be prefixed with `@phpstan-`. This includes `@var`, `@param`, `@return`, `@throws`, `@param-out`, `@property`, `@method`, and all [generics-related ones](/writing-php-code/generics):

```php
/**
 * @param string[] $names
 * @param int $limit
 * @phpstan-param non-empty-list<non-empty-string> $names
 */
function foo(array $names, int $limit) { ... }
```

When both variants describe the same thing, the prefixed one wins. Here `$names` is `non-empty-list<non-empty-string>` and `$limit` is `int`.

This is useful in the context of advanced types and [generics](/writing-php-code/generics). IDEs and other PHP tools might not understand the advanced types that PHPStan takes advantage of. So you can leave the ordinary `@param` in the PHPDoc and add a `@phpstan-param` with an advanced type syntax.

Classes named after internal PHP types
-----------------------------------------------------------

When having classes named like `Resource`, `Double`, `Number` (or `Mixed` until PHP 8), there is no possible way to distinguish between either the PHP internal type or the custom class to use in the PHPDoc. By default, PHPStan will consider the type as being the PHP internal type, which means some false-positives can appear.

```php
/**
 * @param Resource $var
 */
public function foo(Resource $var): void { ... }
```

To make PHPStan understand the passed argument must be an instance of a `Resource` object, use a fully-qualified name in the PHPDoc. PHPStan will understand that as the object of `My\Resource` class.

```php
/**
 * @param \My\Resource $var
 */
public function foo(Resource $var): void { ... }
```
