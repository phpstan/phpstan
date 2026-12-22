---
title: Getting Started
searchKeywords:
  - install
  - download
  - what is phpstan
---

PHPStan finds bugs in your PHP code without running it. It reads your whole codebase, works out the type of every variable and expression, and reports code that can't work: calls to methods that don't exist, arguments of the wrong type, values that might be `null`, and much more.

Your tests only check the code they execute. PHPStan checks every line, including the branch nobody has tried yet:

```php
class User
{
	public function __construct(
		public string $name,
		public ?DateTimeImmutable $lastLogin,
	) {
	}
}

function describe(User $user): string
{
	if ($user->lastLogin === null) {
		return sprintf('%s has never logged in', $user->nmae);
	}

	return sprintf('%s logged in on %s', $user->name);
}
```

This is valid PHP, but both branches are broken. PHPStan tells you before your users do:

> Access to an undefined property User::$nmae.

> Call to sprintf contains 2 placeholders, 1 value given.

[Try PHPStan in your browser »](/try)

Will it work on my code?
-------------

Yes. PHPStan analyses any PHP code, whether it's a modern application built on a framework or a procedural codebase that has been around for 15 years.

It learns about types from native type declarations and from [PHPDocs](/writing-php-code/phpdocs-basics), and infers the rest from the code itself. The more precise your types are, the more bugs it can find. You don't have to add them all before you start:

* [Rule levels](/user-guide/rule-levels) go from 0 to 10. Begin with the basic checks and make PHPStan stricter when you're ready.
* [The baseline](/user-guide/baseline) records the errors you have today, so that PHPStan only reports the new ones.
* [Extensions](/user-guide/extension-library) teach PHPStan about Symfony, Laravel, Doctrine, PHPUnit, and other frameworks and libraries.

Installation
-------------

Require PHPStan in [Composer](https://getcomposer.org/):

```bash
composer require --dev phpstan/phpstan
```

Composer will install PHPStan's executable in its `bin-dir` which defaults to `vendor/bin`.

PHPStan needs PHP 7.4 or newer to run. If your code runs on a different PHP version than PHPStan does, tell PHPStan about it with the [`phpVersion`](/config-reference#phpversion) option.

The Composer package also contains [PHPStan Turbo](/user-guide/turbo), a native extension that makes the analysis about 60% faster. PHPStan enables it automatically on PHP 8.2 and newer.

<details>
<summary>Installing without Composer</summary>

You can download the [latest PHAR](https://github.com/phpstan/phpstan/releases) and just use that. But without Composer, you won't be able to install and use [PHPStan extensions](/user-guide/extension-library), and you'll have to [install PHPStan Turbo with PIE](/user-guide/turbo#installing-with-pie).

You can also [run PHPStan in Docker](/user-guide/docker).

The PHAR and the bundled Turbo extension binaries can be verified with [build attestations](/user-guide/build-attestations).

</details>

First run
-------------

Run the `analyse` command and point it to the directories with your code:

```bash
vendor/bin/phpstan analyse src tests
```

<div class="bg-blue-100 border-l-4 border-blue-500 text-blue-700 p-4 mb-4" role="alert">

You should only analyse files with the code you've written yourself. There's no need to analyse the `vendor` directory with 3rd party dependencies because it's not in your power to fix all the mistakes made by the developers you don't work with directly.

Yes, PHPStan needs to know about all the classes, interfaces, traits, and functions your code uses, but that's achieved through [discovering symbols](/user-guide/discovering-symbols), not by including the files in the analysis.
</div>

This first run uses level 0, which only does the most basic checks. Each error comes with the file, the line, and [an identifier](/error-identifiers). Look the identifier up to learn why the error is reported and how to fix it.

If PHPStan reports a class or a function that you know exists, it doesn't know where to look for it. [Discovering Symbols](/user-guide/discovering-symbols) explains how to fix that.

Save your settings in a configuration file
-------------

Create a file called `phpstan.neon` in the root of your project, so that you don't have to repeat the options on every run and everyone on your team gets the same results:

```neon
parameters:
	level: 2
	paths:
		- src
		- tests
```

PHPStan picks the file up automatically:

```bash
vendor/bin/phpstan analyse
```

All the options are described in the [Config Reference](/config-reference).

Where to go next
-------------

1. Get to zero errors on a low level. [Fix them](/error-identifiers), [ignore](/user-guide/ignoring-errors) the few you can't fix, or put all of them in [the baseline](/user-guide/baseline).
2. Run PHPStan in your CI pipeline. It exits with a non-zero code when it finds an error, so the build fails before the bug gets merged.
3. Install the [extensions](/user-guide/extension-library) for the frameworks and libraries you use.
4. [Raise the level](/user-guide/rule-levels) one step at a time. The more PHPStan knows about your types, the more it finds. [PHPDocs Basics](/writing-php-code/phpdocs-basics) shows how to describe what native types can't.
