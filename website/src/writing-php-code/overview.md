---
title: Writing PHP Code
---

PHPStan understands the types you write in native PHP. It also reads PHPDocs, where you can describe much more: what's inside an array, which exceptions a method throws, or how a return type depends on an argument. And it follows your code to find out how types change from line to line.

Writing PHPDocs
-------------------

### PHPDocs Basics

Start here. How to write `@param`, `@return`, and `@var`, how PHPDocs are inherited, and a list of all the tags PHPStan supports.

[Learn more »](/writing-php-code/phpdocs-basics)

### Describing Functions

Your function throws an exception, calls a callback, changes a parameter passed by reference, or has side effects.

[Learn more »](/writing-php-code/describing-functions)

### Describing Classes

Your class has magic properties and methods, or you want to control how it's used and extended: readonly, final, sealed, deprecated, or internal.

[Learn more »](/writing-php-code/describing-classes)

Types
-------------------

### PHPDoc Types

A reference of all the types you can use in PHPDocs, from `non-empty-string` and `int<0, 100>` to array shapes and callables.

[Learn more »](/writing-php-code/phpdoc-types)

### Generics

Write a collection or a repository once, and let PHPStan remember what type it works with.

[Learn more »](/writing-php-code/generics)

### Conditional Types

Describe a return type or a parameter type that depends on another argument.

[Learn more »](/writing-php-code/conditional-types)

### Type Aliases

Give a name to a long type and use it in more places.

[Learn more »](/writing-php-code/type-aliases)

How PHPStan follows code
-------------------

### Narrowing Types

After a check like `instanceof`, `isset()`, or `in_array()`, PHPStan knows more about the variable. You can teach it about your own type-checking functions too.

[Learn more »](/writing-php-code/narrowing-types)

### Solving Undefined Variables

PHPStan says that a variable might not be defined, but you know that it always is.

[Learn more »](/writing-php-code/solving-undefined-variables)
