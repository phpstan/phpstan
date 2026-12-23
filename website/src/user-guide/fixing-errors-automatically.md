---
title: Fixing Errors Automatically
searchKeywords:
  - fix
  - autofix
  - auto-fixable
  - fixable
---

<div class="text-xs inline-block border border-green-600 text-green-800 bg-green-100 rounded px-1 mb-4">Available in PHPStan 2.3.5</div>

PHPStan can fix some of the errors it reports. The most common use is cleaning up after errors you have already fixed: `--fix` removes ignores that no longer match anything from your configuration, [the baseline](/user-guide/baseline), and your code.

```bash
vendor/bin/phpstan analyse --fix
```

Errors that can be fixed are marked with 🔧 in the default table output, which also says how many there are. The command rewrites your files, so commit your work first and review the diff afterwards.

Reviewing fixes in PHPStan Pro
------------------

To review the fixes before they are written, use [PHPStan Pro](https://phpstan.org/blog/introducing-phpstan-pro){.phpstan-pro-label}. It shows you the diff of each fix, you can leave out the ones you don't want, and apply the rest at once:

<video class="w-full aspect-[1656/1080] mb-8 border border-gray-200 rounded-lg overflow-hidden" autoplay muted loop playsinline poster="/images/phpstan-pro-fix-poster.jpg">
  <source src="/images/phpstan-pro-fix.mp4" type="video/mp4">
</video>

Try out [PHPStan Pro](https://phpstan.org/blog/introducing-phpstan-pro){.phpstan-pro-label} by running PHPStan with `--pro` or by going to [account.phpstan.com](https://account.phpstan.com/) and creating an account.

Removing unused ignores
------------------

When you fix an error that was ignored, PHPStan [reports the ignore as unused](/user-guide/ignoring-errors#reporting-unused-ignores). In a project with a large baseline, a single refactoring can leave dozens of these behind. Run PHPStan with `--fix` instead of deleting them by hand or generating the whole baseline again.

An entry that no longer matches any error is removed from `ignoreErrors`, both in your configuration file and in the baseline. When an entry matches fewer errors than its `count`, the count is lowered:

```diff-neon
 parameters:
 	ignoreErrors:
 		-
 			message: '#^Cannot call method format\(\) on DateTimeImmutable\|null\.$#'
 			identifier: method.nonObject
-			count: 3
+			count: 1
 			path: src/Invoice.php
-
-		-
-			message: '#^Method App\\Newsletter\:\:send\(\) has no return type specified\.$#'
-			identifier: missingType.return
-			count: 1
-			path: src/Newsletter.php
```

Unlike `--generate-baseline`, `--fix` never adds errors to the baseline. If an entry matches more errors than its `count`, PHPStan keeps reporting it.

Unused `@phpstan-ignore` comments are removed from the code. If only some of the identifiers in a comment are unused, the others stay:

```diff-php
-return $this->note !== null; // @phpstan-ignore return.type (the note is always there)
+return $this->note !== null;
```

Replacing `@phpstan-ignore-line`
------------------

`@phpstan-ignore-line` and `@phpstan-ignore-next-line` ignore every error on the line, including those that appear there later. Set [`reportIgnoresWithoutComments`](/config-reference#reportignoreswithoutcomments) to `true` and run `--fix` to replace them with `@phpstan-ignore` and the identifiers of the errors that are there now:

```diff-php
-// @phpstan-ignore-next-line Legacy code
+// @phpstan-ignore echo.nonString (Legacy code)
 echo $foo;
```

Fixing your code
------------------

Some rules also know how to fix the code they report. For example, PHPStan can:

* Remove `#[Override]` from a method that doesn't override anything, or add it where it's missing if you turn on [`checkMissingOverrideMethodAttribute`](/config-reference#checkmissingoverridemethodattribute)
* Replace the backtick operator, deprecated in PHP 8.5, with `shell_exec()`
* Add missing return types and remove types that are never returned, with [bleeding edge](/blog/what-is-bleeding-edge) enabled
* Use more specific PHPUnit assertions, with [phpstan-phpunit](https://github.com/phpstan/phpstan-phpunit) installed
* Remove useless casts, with [phpstan-strict-rules](https://github.com/phpstan/phpstan-strict-rules) installed

See the [list of all auto-fixable errors](/error-identifiers#auto-fixable).

If a fix adds a class name to your code, [`fixer.importNames`](/config-reference#fixer.importnames) and [`fixer.preferSelf`](/config-reference#fixer.preferself) decide how it's written.

Fixing ignored errors
------------------

`--fix` leaves the errors you have ignored alone. Use `--fix-ignored` to fix those that are auto-fixable, whether they are ignored in the configuration, in the baseline, or by a comment. It also removes the ignores these errors leave behind. Pass both options to fix reported and ignored errors at once:

```bash
vendor/bin/phpstan analyse --fix --fix-ignored
```

How fixing works
------------------

Fixes preserve the formatting of the surrounding code. Fixing one error can make another one fixable, and two fixes can touch the same lines. PHPStan therefore analyses the fixed code again and keeps fixing in rounds until nothing fixable is left, 10 rounds at most. Thanks to the [result cache](/user-guide/result-cache), each round only analyses the changed files and the files that depend on them.

The exit code is 0 when every fixable error was fixed. It's 1 when some are left, and also when there was nothing to fix. Errors that can't be fixed automatically don't affect it, so run PHPStan without `--fix` to see them.

Making your own rules fixable
------------------

Your [custom rules](/developing-extensions/rules) can offer fixes too. [Learn how to write auto-fixable rules »](/developing-extensions/rules#auto-fixable-rules)
