---
title: Solving Undefined Variables
searchKeywords:
  - might not be defined
  - early terminating
---

PHPStan follows every path that leads to a line of code. If a variable isn't assigned on any of them, PHPStan reports it as undefined. If it's assigned only on some of them, PHPStan reports on [level 1](/user-guide/rule-levels) and up:

> Variable $foo might not be defined.

The best fix is usually to assign the variable on every path, for example by giving it a default value at the top. This page covers the situations where you know the variable is always defined, but PHPStan reports it anyway.

A function call ends the script
-------------------------

Consider this example:

```php
if (somethingIsTrue()) {
	$foo = true;
} elseif (orSomethingElseIsTrue()) {
	$foo = false;
} else {
	$this->redirect('homepage');
}

doFoo($foo); // Variable $foo might not be defined.
```

The variable `$foo` is always defined, because `redirect()` stops the execution by throwing an internal exception. PHPStan [doesn't look inside called functions](/user-guide/troubleshooting-types#what-phpstan-doesn%E2%80%99t-do), so you have to tell it. Put `@return never` above the function or method:

```php
/**
 * @return never
 */
public function redirect(string $destination): void
{
	throw new RedirectException($destination);
}
```

On PHP 8.1 and newer you can use the native `never` return type instead.

If the method comes from 3<sup>rd</sup> party code, you can correct its PHPDoc in a [stub file](/user-guide/stub-files), or list it in the [configuration file](/config-reference). Methods go under `earlyTerminatingMethodCalls` with the class they're called on, functions under `earlyTerminatingFunctionCalls`:

```neon
parameters:
	earlyTerminatingMethodCalls:
		Nette\Application\UI\Presenter:
			- redirect
			- redirectUrl
			- sendJson
			- sendResponse
	earlyTerminatingFunctionCalls:
		- redirect
```

The variable is assigned under a condition
-------------------------

PHPStan remembers which condition a variable depends on. If you repeat the condition, the variable is defined:

```php
if ($isAdmin) {
	$permissions = loadPermissions();
}

// 200 lines later:

if ($isAdmin) {
	print_r($permissions); // OK
}
```

This stops working when something in the condition changes in between, because PHPStan can no longer be sure that both conditions have the same result:

```php
if ($isAdmin) {
	$permissions = loadPermissions();
}

$isAdmin = $user->isAdmin();

if ($isAdmin) {
	print_r($permissions); // Variable $permissions might not be defined.
}
```

Move the code that uses the variable to the first `if`, or assign a default value before it.

If the variable really can be undefined, check it with `isset($permissions)` or `$permissions ?? []`. PHPStan understands both.

The variable is assigned in a loop
-------------------------

The body of a `foreach` doesn't run at all when the array is empty:

```php
/** @param list<int> $numbers */
function lastNumber(array $numbers): int
{
	foreach ($numbers as $number) {
		$last = $number;
	}

	return $last; // Variable $last might not be defined.
}
```

If the array always has at least one item, say so with the type `non-empty-list<int>` or `non-empty-array<int>`. PHPStan then checks that nobody calls the function with an empty array. Otherwise assign the variable before the loop.

The variable is assigned in try
-------------------------

When a `catch` block lets the execution continue, the assignment in `try` might not have happened:

```php
try {
	$response = $client->send($request);
} catch (ClientException $e) {
	$logger->error($e->getMessage());
}

echo $response->getBody(); // Variable $response might not be defined.
```

Return, throw, or assign the variable in the `catch` block. Precise `@throws` tags help PHPStan too. [Learn more about the analysis of try-catch-finally »](/blog/precise-try-catch-finally-analysis)

The variable comes from an included file
-------------------------

Templates and other included files use variables that were assigned somewhere else. Declare them with `@var` at the top of the file:

```php
<?php
/**
 * @var string $title
 * @var list<Article> $articles
 */
?>
<h1><?= htmlspecialchars($title) ?></h1>
```

This only works outside of functions. Inside a function, `@var` can change the type of a variable, but it can't make an undefined variable defined.

Making the rules stricter
-------------------------

Some variables are defined even though they're assigned inside a block, like `$i` after `for ($i = 0; $i < 10; $i++)`. If you don't want to rely on that, there are options to make PHPStan report them:

* [`polluteScopeWithLoopInitialAssignments`](/config-reference#pollutescopewithloopinitialassignments)
* [`polluteScopeWithAlwaysIterableForeach`](/config-reference#pollutescopewithalwaysiterableforeach)
* [`polluteScopeWithBlock`](/config-reference#pollutescopewithblock)
