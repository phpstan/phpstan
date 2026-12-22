---
title: Closure Extensions
---

Parameter Closure Type
---------------

Sometimes, you might want to change the type of a closure parameter to a function or method call based on the context. For example, the closure might have a generic argument, and you want to change the inner type.

You can create an extension that implements [MethodParameterClosureTypeExtension](https://apiref.phpstan.org/__BRANCH__/PHPStan.Type.MethodParameterClosureTypeExtension.html):

```php
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Reflection\ParameterReflection;

interface MethodParameterClosureTypeExtension
{
 public function isMethodSupported(
  MethodReflection $methodReflection,
  ParameterReflection $parameter,
 ): bool;
 
 public function getTypeTypeFromMethodCall(
  MethodReflection $methodReflection,
  MethodCall $methodCall,
  ParameterReflection $parameter,
  Scope $scope,
 ): ?Type;
}
```

The implementation needs to be registered in your [configuration file](/config-reference):

```yaml
services:
 -
  class: MyApp\PHPStan\SomeParameterClosureTypeExtension
  tags:
   - phpstan.methodParameterClosureTypeExtension
```

Alternatively, register it with the [`#[AutowiredService]` attribute](/developing-extensions/dependency-injection-configuration#attribute-services) on the class. The `phpstan.methodParameterClosureTypeExtension` tag is added automatically based on the implemented interface.

There's also analogous functionality for:

* **static methods** using [`StaticMethodParameterClosureTypeExtension`](https://apiref.phpstan.org/__BRANCH__/PHPStan.Type.StaticMethodParameterClosureTypeExtension.html) interface and `phpstan.staticMethodParameterClosureTypeExtension` service tag.
* **functions** using [`FunctionParameterClosureTypeExtension`](https://apiref.phpstan.org/__BRANCH__/PHPStan.Type.FunctionParameterClosureTypeExtension.html) interface and `phpstan.functionParameterClosureTypeExtension` service tag.

Parameter Closure This
---------------

<div class="text-xs inline-block border border-green-600 text-green-800 bg-green-100 rounded px-1 mb-4">Available in PHPStan 2.1.23</div>

While PHPStan supports `@param-closure-this` to [change the meaning of `$this`](/writing-php-code/describing-functions#callables) inside closures, sometimes static PHPDocs are not sufficient or don't have the necessary context to describe the closure's `$this` parameter.

You can create an extension that implements [MethodParameterClosureThisExtension](https://apiref.phpstan.org/__BRANCH__/PHPStan.Type.MethodParameterClosureThisExtension.html):

```php
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Reflection\ParameterReflection;

interface MethodParameterClosureThisExtension
{
 public function isMethodSupported(
  MethodReflection $methodReflection,
  ParameterReflection $parameter,
 ): bool;
 
 public function getClosureThisTypeFromMethodCall(
  MethodReflection $methodReflection,
  MethodCall $methodCall,
  ParameterReflection $parameter,
  Scope $scope,
 ): ?Type;
}
```

The implementation needs to be registered in your [configuration file](/config-reference):

```yaml
services:
 -
  class: MyApp\PHPStan\SomeParameterClosureThisExtension
  tags:
   - phpstan.methodParameterClosureThisExtension
```

Alternatively, register it with the [`#[AutowiredService]` attribute](/developing-extensions/dependency-injection-configuration#attribute-services) on the class. The `phpstan.methodParameterClosureThisExtension` tag is added automatically based on the implemented interface.

There's also analogous functionality for:

* **static methods** using [`StaticMethodParameterClosureThisExtension`](https://apiref.phpstan.org/__BRANCH__/PHPStan.Type.StaticMethodParameterClosureThisExtension.html) interface and `phpstan.staticMethodParameterClosureThisExtension` service tag.
* **functions** using [`FunctionParameterClosureThisExtension`](https://apiref.phpstan.org/__BRANCH__/PHPStan.Type.FunctionParameterClosureThisExtension.html) interface and `phpstan.functionParameterClosureThisExtension` service tag.

### Binding scope and generated subclasses

The type returned by a parameter closure this extension also determines the closure's binding scope. Returning `new ObjectType(BaseTestCase::class)` allows the closure to access private members declared by `BaseTestCase`, as well as its protected members.

If a framework binds the closure to a generated subclass, private members of the base class are inaccessible at runtime. Return the subclass type to model that scope:

```php
return new ObjectType($generatedClassReflection->getName(), null, $generatedClassReflection);
```

The subclass must be known to [ReflectionProvider](https://apiref.phpstan.org/__BRANCH__/PHPStan.Reflection.ReflectionProvider.html). Returning an invented class name from `Type::getObjectClassNames()` does not register that class. PHPStan skips binding scope classes it cannot reflect.

For an anonymous subclass, `ReflectionProvider::getAnonymousClassReflection()` can provide and register the reflection. Pass a `PhpParser\Node\Stmt\Class_` node that describes the subclass, including its fully qualified parent and any traits, and the scope containing the call. Anonymous class reflections are cached by source file and position, so the node needs a stable position that does not collide with other anonymous classes or generated contexts.

With the subclass as the binding scope, protected base members remain accessible and private base members are reported. This also applies to arrow functions. Static closures do not receive `$this` from these extensions.

Tracking dependencies for the result cache
---------------

<div class="text-xs inline-block border border-green-600 text-green-800 bg-green-100 rounded px-1 mb-4">Available in PHPStan 2.3.0</div>

If the extension reads something PHPStan doesn't know about to resolve the type, like a configuration file, typehint the `$scope` parameter as `Scope&DependencyTracker` in the PHPDoc and track it with `$scope->trackFileDependency()` or one of the other `DependencyTracker` methods. When it changes, the [result cache](/user-guide/result-cache) analyses the file with the call again. This applies to both parameter closure type and parameter closure this extensions. [Learn more »](/developing-extensions/result-cache-meta-extensions#tracking-dependencies-on-files)
