---
title: Type System
---

PHPStan's type system is a collection of classes implementing the common [`PHPStan\Type\Type`](https://apiref.phpstan.org/__BRANCH__/PHPStan.Type.Type.html) interface to inform the analyser about relationships between types, and their behaviour.

To retrieve the type of an [AST](/developing-extensions/abstract-syntax-tree) expression, you need to call the `getType()` method on the [Scope](/developing-extensions/scope) object.

Each type that we can encounter in PHP language and [in PHPDocs](/writing-php-code/phpdoc-types) has [an implementation counterpart](https://apiref.phpstan.org/__BRANCH__/namespace-PHPStan.Type.html) in PHPStan:

<details class="typesystem-types">
    <summary class="text-blue-500 font-bold">Show table of <code>PHPStan\Type\Type</code> implementations</summary>

| Type                          | PHPStan class                                        |
|-------------------------------|------------------------------------------------------|
| `mixed`                       | `PHPStan\Type\MixedType`                             |
| `Foo` (object of class `Foo`) | `PHPStan\Type\ObjectType`                            |
| `Foo<T>`                      | `PHPStan\Type\Generic\GenericObjectType`             |
| `object`                      | `PHPStan\Type\ObjectWithoutClassType`                |
| `array`                       | `PHPStan\Type\ArrayType`                             |
| `int`                         | `PHPStan\Type\IntegerType`                           |
| Integer interval              | `PHPStan\Type\IntegerRangeType`                      |
| `float`                       | `PHPStan\Type\FloatType`                             |
| `null`                        | `PHPStan\Type\NullType`                              |
| `string`                      | `PHPStan\Type\StringType`                            |
| `class-string`                | `PHPStan\Type\ClassStringType`                       |
| `class-string<T>`             | `PHPStan\Type\Generic\GenericClassStringType`        |
| `static`                      | `PHPStan\Type\StaticType`                            |
| `$this`                       | `PHPStan\Type\ThisType`                              |
| `void`                        | `PHPStan\Type\VoidType`                              |
| `callable`                    | `PHPStan\Type\CallableType`                          |
| `iterable`                    | `PHPStan\Type\IterableType`                          |
| `never`                       | `PHPStan\Type\NeverType`                             |
| Enum case (Foo::LOREM)        | `PHPStan\Type\Enum\EnumCaseObjectType`               |


In some cases PHPStan knows about the literal value of an expression. These classes implement the `PHPStan\Type\ConstantType` interface:

| Type                                                         | PHPStan class                               |
|--------------------------------------------------------------|---------------------------------------------|
| [Array shapes](/writing-php-code/phpdoc-types#array-shapes)  | `PHPStan\Type\Constant\ConstantArrayType`   |
| `true` and `false`                                           | `PHPStan\Type\Constant\ConstantBooleanType` |
| Integers                                                     | `PHPStan\Type\Constant\ConstantIntegerType` |
| Floats                                                       | `PHPStan\Type\Constant\ConstantFloatType`   |
| Strings                                                      | `PHPStan\Type\Constant\ConstantStringType`  |

Some types exist to only consist of other types (learn more about [union vs. intersection types](/blog/union-types-vs-intersection-types):

| Type                          | PHPStan class                         |
|-------------------------------|---------------------------------------|
| Union types                   | `PHPStan\Type\UnionType`              |
| Intersection types            | `PHPStan\Type\IntersectionType`       |

Some advanced types are implemented by combining different types in an intersection type:

| Type                          | First PHPStan class        | Second PHPStan class     |
|-------------------------------|----------------------------|--------------------------|
| `non-empty-string`            | `PHPStan\Type\StringType`  | `PHPStan\Type\Accessory\AccessoryNonEmptyStringType` |
| `numeric-string`              | `PHPStan\Type\StringType`  | `PHPStan\Type\Accessory\AccessoryNumericStringType`  |
| `callable-string`             | `PHPStan\Type\StringType`  | `PHPStan\Type\CallableType`                          |
| `literal-string`              | `PHPStan\Type\StringType`  | `PHPStan\Type\Accessory\AccessoryLiteralStringType`  |
| `non-empty-array`             | `PHPStan\Type\ArrayType`   | `PHPStan\Type\Accessory\NonEmptyArrayType`           |
| After asking about `method_exists()` | Any object type     | `PHPStan\Type\Accessory\HasMethodType`               |
| After asking about `property_exists()` | Any object type     | `PHPStan\Type\Accessory\HasPropertyType`           |
| After asking about `isset()` or `array_key_exists()` | `PHPStan\Type\ArrayType`    | `PHPStan\Type\Accessory\HasOffsetType`           |

[Generic template types](/blog/generics-in-php-using-phpdocs) are represented with classes that implement the `PHPStan\Type\Generic\TemplateType` interface. This table describes which implementation is used for different bounds (the X in `@template T of X`):

| Type                          | PHPStan class                                        |
|-------------------------------|------------------------------------------------------|
| `mixed` or no bound           | `PHPStan\Type\Generic\TemplateMixedType`               |
| `Foo` (object of class `Foo`) | `PHPStan\Type\Generic\TemplateObjectType`              |
| `Foo<T>`                      | `PHPStan\Type\Generic\TemplateGenericObjectType`       |
| `object`                      | `PHPStan\Type\Generic\TemplateObjectWithoutClassType`  |
| `int`                         | `PHPStan\Type\Generic\TemplateIntegerType`             |
| `string`                      | `PHPStan\Type\Generic\TemplateStringType`              |
| Union types                   | `PHPStan\Type\Generic\TemplateUnionType`               |

</details>

What can a type tell us?
-----------------

The [`PHPStan\Type\Type`](https://apiref.phpstan.org/__BRANCH__/PHPStan.Type.Type.html) interface offers many methods to ask about the capabilities of values of this specific type. Following list is by no means complete, please see the interface code for more details.

The `describe()` method returns a string representation (description) of the type, which is useful for error messages. For example `StringType` returns `'string'`.

The `accepts()` method tells us whether the type accepts a different type. For example `IntegerType` accepts a different `IntegerType` or `ConstantIntegerType`. The `accepts()` method doesn't return a boolean, but a [`TrinaryLogic`](/developing-extensions/trinary-logic) object. This method shouldn't be used for [querying a specific type](#querying-a-specific-type) because the `accepts()` semantics are complicated. For example `FloatType` also accepts `IntegerType`.

There are methods that answer questions about properties, methods, and constants accessed on a type. The `get*` methods return [reflection](/developing-extensions/reflection) objects.

* `canAccessProperties(): TrinaryLogic`
* `hasProperty(string $propertyName): TrinaryLogic`
* `getProperty(string $propertyName, Scope $scope): PropertyReflection`
* `canCallMethods(): TrinaryLogic`
* `hasMethod(string $methodName): TrinaryLogic`
* `getMethod(string $methodName, Scope $scope): MethodReflection`
* `canAccessConstants(): TrinaryLogic`
* `hasConstant(string $constantName): TrinaryLogic`
* `getConstant(string $constantName): ConstantReflection`

It's safe to call a `get*` method only after making sure that call to `has*` method with the same argument returns `yes`.

Querying a specific type
-----------------

If we need to know whether we are working with a specific type, there are multiple ways to do it and it might seem they all work until we realize there's an edge case that's not covered by one of the naive approaches.

If we want to know that we're working with a `string`, the first thing that comes to mind is to do `$type instanceof StringType`. But that's not going to work if we have a `numeric-string` (an `IntersectionType` consisting of `StringType` and `AccessoryNumericStringType` as can be seen in the table above). Neither it's going to work if we have a union of literal strings, like `'foo'|'bar'`.

Asking about an array with `$type instanceof ArrayType` is also a wrong approach - it's not going to work for unions of `ConstantArrayType` and it's not going to work for `non-empty-array` - which is an `IntersectionType` with `NonEmptyArrayType`.

The best way to ask about a specific type is the `PHPStan\Type\Type::isSuperTypeOf(Type $type): TrinaryLogic` method. To understand how it works we need to imagine types as circles. The biggest circle containing all other types is `mixed` (also known as the [top type](https://en.wikipedia.org/wiki/Top_type)). The smallest circle that's empty (doesn't contain any type besides itself) is `never` (also known as the [bottom type](https://en.wikipedia.org/wiki/Bottom_type)).

This visual image of overlapping circles tells us how `isSuperTypeOf()` always responds. Let's say we draw a hierarchy of `Throwable` - `Exception` - `InvalidArgumentException`. It can look like this:

<img class="ml-auto mr-auto w-96 mb-8" src="/images/issupertypeof-1.png" />

Let's say we have three `Type` objects: `new ObjectType(\Throwable::class)` (T), `new ObjectType(\Exception::class)` (E), and `new ObjectType(\InvalidArgumentException)` (IAE). Asking both `T->isSuperTypeOf(E)` and `T->isSuperTypeOf(IAE)` will return `yes`. Because `T` is the largest circle and contains both `E` and `IAE`.

If we ask `E->isSuperTypeOf(T)`, it returns `maybe`. Because in runtime `T` might contain something that falls inside the `E` circle (like `InvalidArgumentException`) or something that falls outside of the `E` circle (like `TypeError`).

If we add `new ObjectType(\stdClass::class)` (S) to the mix, both `T->isSuperTypeOf(S)` and `S->isSuperTypeOf(T)` return `no` because the `S` type is a separate circle from the `T` type.

These relationships work between all types, as long as you imagine the circles correctly.

Circling back to our original examples, the correct way to ask whether `PHPStan\Type\Type` is a `string`, use this piece of code:

```php
use PHPStan\Type\StringType;

/// ...

$isString = (new StringType())->isSuperTypeOf($type);
if ($isString->yes()) {
    // we definitely have a string in $type,
    // such as StringType or a UnionType of ConstantStringType objects
} elseif ($isString->maybe()) {
    // we might have a string in $type
    // it might be string|null or even mixed
} else {
    // we definitely don't have a string in $type
    // so it's for example an int or something else
}
```

In PHPStan 1.10 and later there are also new and easy shortcut methods like `Type::isString(): TrinaryLogic` that will tell you the same thing.

<div class="bg-blue-100 border-l-4 border-blue-500 text-blue-700 p-4 mb-4" role="alert">

Read an article on the same topic: [Why Is instanceof *Type Wrong and Getting Deprecated?](/blog/why-is-instanceof-type-wrong-and-getting-deprecated)

</div>

Type normalization
-----------------

Types in non-canonical form can and should be simplified. If we write `mixed|int` (a union type) into a PHPDoc, PHPStan normalizes the type to `mixed`, because `int` is already contained in `mixed`. Keeping the `int` in the union doesn't add any extra information. The supertype always wins.

If we write `mixed&int` (an intersection type), it's normalized to `int`. The subtype always wins.

Type normalization also prevents some invalid types to exist, like `string&int` - that's normalized to `never` and detected as an error by PHPStan rules.

When creating custom types like:

```php
$union = new UnionType([$a, $b, $c]);
$intersection = new IntersectionType([$a, $b, $c]);
```

Consider using `PHPStan\Type\TypeCombinator` instead to kick off the type normalization:

```php
$union = TypeCombinator::union($a, $b, $c);
$intersection = TypeCombinator::intersect($a, $b, $c);
```

Recursive types
-----------------

A recursive type contains itself. It describes nested data of any depth, like a tree or the result of `json_decode()`. Users write it as a [type alias that refers to itself](/writing-php-code/phpdoc-types#global-type-aliases):

```php
/**
 * @phpstan-type Nested = array<string, string|Nested>
 */
```

### The type and the reference

A recursive type is made of two classes:

* `PHPStan\Type\RecursiveType` is the type itself. It holds a body, like `array<string, string|Nested>`.
* `PHPStan\Type\RecursiveTypeReference` stands in the body wherever the type contains itself (the inner `Nested`). When the `RecursiveType` is created, it binds the references in its body to itself, and a bound reference answers every question like the `RecursiveType` it refers to.

The two parts of the `Type` interface treat them differently:

* **Methods that answer questions about values** (`isArray()`, `getIterableValueType()`, `getOffsetValueType()`, `hasMethod()`, `isSuperTypeOf()`, `accepts()`…) are asked on the body *unfolded* one level: the body with the references replaced by the `RecursiveType` itself. So what you take out of a recursive type is the recursive type again, never a reference. For the type above, `getIterableValueType()` returns `array<string, Nested|string>|string`, where `array<string, Nested|string>` is the `RecursiveType`.
* **Methods that walk the structure of a type** (`describe()`, `equals()`, `traverse()`, `generalize()`, `getReferencedClasses()`…) work on the body and stop at the references. That's why `describe()` finishes and prints `array<string, Nested|string>`, and why [`TypeTraverser::map()`](https://apiref.phpstan.org/__BRANCH__/PHPStan.Type.TypeTraverser.html) visits the `RecursiveType`, its body, and finally the `RecursiveTypeReference`, without going round in circles.

Comparisons like `isSuperTypeOf()`, `accepts()` and `equals()` between two recursive types eventually come back to comparing the same pair of types one level deeper. At that point PHPStan assumes the answer is yes, because nothing compared so far says otherwise. This makes `Nested` a supertype of `array{a: array{b: string}}` and equal to another instance built the same way.

A recursive type has infinitely many values, so `getFiniteTypes()` returns an empty array.

### Creating a recursive type in an extension

To return a recursive type from an extension, for example from a [dynamic return type extension](/developing-extensions/dynamic-return-type-extensions), use `RecursiveType::create()`. The callback receives the reference and returns the body:

```php
use PHPStan\Type\ArrayType;
use PHPStan\Type\RecursiveType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;

// array<string, string|array<string, string|...>>
$type = RecursiveType::create(
	static fn (Type $self): Type => new ArrayType(
		new StringType(),
		TypeCombinator::union(new StringType(), $self),
	),
);
```

Don't call the constructors of `RecursiveType` and `RecursiveTypeReference` directly; `create()` takes care of the ids that tell the references of nested recursive types apart.

The reference has to be guarded: it must appear below an array, an iterable, a generic object, an array shape, or a callable. A body like `TypeCombinator::union($self, new IntegerType())` (`A = A|int`) doesn't describe any value, and `create()` throws `ShouldNotHappenException` for it. If the callback doesn't use the reference at all, `create()` returns the body as it is, not a `RecursiveType`.

### What to be careful about

**Walking nested values needs a guard.** Asking a recursive type for its nested values gives you the same type again, so a loop or a recursive function that descends until there's nothing left to descend into never stops. This loops forever:

```php
// collect the leaves of a nested array - DON'T do this
$arrayType = new ArrayType(new MixedType(), new MixedType());
while ($type->isArray()->yes()) {
	$valueType = $type->getIterableValueType();
	$leafTypes[] = TypeCombinator::remove($valueType, $arrayType);
	// for a recursive type, $type is now the very same type again
	$type = TypeCombinator::intersect($valueType, $arrayType);
}
```

Remember the types you already visited and skip them when they come back. Compare them with `equals()`, because the type that comes back can be a new object that's equal to the one you saw:

```php
$arrayType = new ArrayType(new MixedType(), new MixedType());
$leafTypes = [];
$visited = [];
$pending = [$type];
while ($pending !== []) {
	$type = array_pop($pending);
	foreach ($visited as $visitedType) {
		if ($visitedType->equals($type)) {
			continue 2;
		}
	}
	$visited[] = $type;

	$valueType = $type->getIterableValueType();
	$leafTypes[] = TypeCombinator::remove($valueType, $arrayType);
	$nestedType = TypeCombinator::intersect($valueType, $arrayType);
	if (!$nestedType instanceof NeverType) {
		$pending[] = $nestedType;
	}
}
```

The same applies to everything that unfolds the type: `getOffsetValueType()` in a loop over keys, a recursive function computing the depth of nested arrays, or a `TypeTraverser::map()` callback that calls `$traverse()` on the result of `getIterableValueType()` instead of on the type it was given. A limit on the depth also works when the result doesn't have to be exact.

**Prefer `TypeTraverser::map()` for transforming types.** It walks the structure, so it stops at the references, and when the callback changes the body, `RecursiveType` rebuilds itself around the new body. Mapping `string` to `int` in `Nested` gives a recursive type with `int` keys and values at every depth. Return the `RecursiveTypeReference` from the callback unchanged; replacing it removes the recursion.

**Don't take a reference out of its type.** A reference found by walking the body still answers like its `RecursiveType`, but it's only meaningful inside it: placed somewhere else, it keeps referring to a type that isn't there. Use the `RecursiveType`, or the value returned by methods like `getIterableValueType()`, instead.

**Don't count on `instanceof RecursiveType`.** A recursive type can be a member of a union or an intersection (`Nested&non-empty-array`) like any other type. Ask it questions through the `Type` methods as described in [Querying a specific type](#querying-a-specific-type).

Considerations for custom types
-----------------

You can also implement a custom type, usually representing a subtype of a more general type. This is typically done by extending an existing Type implementation, like [`StringType`](https://apiref.phpstan.org/__BRANCH__/PHPStan.Type.StringType.html) or [`ObjectType`](https://apiref.phpstan.org/__BRANCH__/PHPStan.Type.ObjectType.html). The methods you'll always need to override in your implementation are:

* `public function describe(VerbosityLevel $level): string`
* `public function equals(Type $type): bool`
* `public function isSuperTypeOf(Type $type): TrinaryLogic`
* `public function accepts(Type $type, bool $strictTypes): TrinaryLogic`

It's important to correctly implement and test the `isSuperTypeOf()` method. It tells the relationships between types - which one is more general and which one is more specific (see [Querying a specific type](#querying-a-specific-type). The best way to test this method is through `TypeCombinator::union()` (a more general type should win) and `TypeCombinator::intersect()` (a more specific type should win).

For example if you're implementing your own `UuidStringType`, `TypeCombinator::union(new StringType(), new UuidStringType())` should result in `StringType`. On the other hand, `TypeCombinator::intersect(new StringType(), new UuidStringType())` should result in `UuidStringType`. PHPStan has excessive tests for the built-in types in [TypeCombinatorTest](https://github.com/phpstan/phpstan-src/blob/__BRANCH__/tests/PHPStan/Type/TypeCombinatorTest.php) which is a great starting point to learn from.

Once you have your own `PHPStan\Type\Type` implementation, you can add support for it in PHPDocs [through a custom TypeNodeResolverExtension](/developing-extensions/custom-phpdoc-types).
