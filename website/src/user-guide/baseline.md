---
title: The Baseline
---

The fundamental way of how PHPStan handles and accommodates analysis of codebases of varying quality is the concept of [rule levels](/user-guide/rule-levels). It allows developers to start using PHPStan on a project right away, and raise the strictness accompanied by a more confident type-safety as they fix the errors.

The usual workflow when introducing PHPStan to the CI pipeline is to get the number of errors reported on level 0 to zero and merge that into the main branch. When the developers feel like it, they can try raising the level by one, go through the list of errors, fix all of them, and enjoy increased strictness from that point on.

Rule levels are serving us well, but they come with a few caveats:

1. Upgrade to a new and more capable version of PHPStan might represent a substantial amount of work —you need to fix all the new errors to keep the same level of analysis.
2. Developers are missing out on real bugs when they’re running one of the lower levels.
3. Introducing new advanced custom rules also comes with the need to fix all the violations before the ability to use them.

This is where the baseline comes into play.

PHPStan allows you to declare the **currently reported list of errors as "the baseline"** and cause it not being reported in subsequent runs. It allows you to be interested in violations only in new and changed code.

It works best when you want to get rid of a few dozen to a few hundred reported errors that you don’t have time or energy to deal with right now. It’s not the best tool when you have 15,000 errors — you should probably spend more time configuring PHPStan or run it with a lower rule level.

Generating the baseline
--------------

If you want to export the current list of errors and use it as the baseline, run PHPStan with `--generate-baseline` option:

```bash
vendor/bin/phpstan analyse --level 7 \
  --configuration phpstan.neon \
  src/ tests/ --generate-baseline
```

It generates the list of errors with the number of occurrences per file and saves it as `phpstan-baseline.neon`. You can also specify a different filename after the `--generate-baseline` CLI option.

This is how the baseline file looks like:

```yaml
parameters:
	ignoreErrors:
		-
			message: "#^Only numeric types are allowed in pre\\-decrement, bool\\|float\\|int\\|string\\|null given\\.$#"
			count: 1
			path: src/Analyser/Scope.php
		-
			message: "#^Anonymous function has an unused use \\$container\\.$#"
			count: 2
			path: src/Command/CommandHelper.php
```

You should then include this file in the [configuration file](/config-reference):

```yaml
includes:
	- phpstan-baseline.neon

parameters:
	# your usual configuration options
```

Next time you run PHPStan, the errors in the baseline will be skipped in the analysis result. You can manage the baseline manually by editing the file, or generate the whole file again by running PHPStan with `--generate-baseline`.

If some of the ignored errors do not occur in the result anymore, PHPStan will let you know. Run PHPStan with [`--fix`](/user-guide/fixing-errors-automatically) to remove these entries from the baseline file, or lower their `count`. You can turn off this behaviour by setting `reportUnmatchedIgnoredErrors` to `false` in the configuration:

```yaml
parameters:
	reportUnmatchedIgnoredErrors: false
```

Viewing the baselined errors
------------------

Did you know [PHPStan Pro](https://phpstan.org/blog/introducing-phpstan-pro){.phpstan-pro-label} lets you browse ignored errors in a beautiful web UI, including those in your baseline? It shows the errors right on the line where they'd be reported if they weren't ignored. When you're ready to fix one, PHPStan Pro removes it from the baseline for you, so that it's reported again:

<video class="w-full aspect-[1656/1080] mb-8 border border-gray-200 rounded-lg overflow-hidden" autoplay muted loop playsinline poster="/images/phpstan-pro-stop-ignoring-poster.jpg">
  <source src="/images/phpstan-pro-stop-ignoring.mp4" type="video/mp4">
</video>

It also shows how the baseline shrinks over time and when you raised the rule level, from your project's Git history:

<video class="w-full aspect-[1656/1080] mb-8 border border-gray-200 rounded-lg overflow-hidden" autoplay muted loop playsinline poster="/images/phpstan-pro-trends-poster.jpg">
  <source src="/images/phpstan-pro-trends.mp4" type="video/mp4">
</video>

Try out [PHPStan Pro](https://phpstan.org/blog/introducing-phpstan-pro){.phpstan-pro-label} by running PHPStan with `--pro` or by going to [account.phpstan.com](https://account.phpstan.com/) and creating an account.

Use-cases for the baseline
------------------

Baseline successfully solves all the problems mentioned above.

### Upgrade to new versions of PHPStan immediately

It’s especially great if you’re on ancient release branches of PHPStan like 0.10.x or even 0.9.x. You might have been postponing the upgrade because you tried it but had been scared away by hundreds of new errors found by PHPStan. But with the baseline, you can take advantage of the new rules immediately. They will be analysing new code you write with a more critical eye, while the issues found in the old code wait silently in the baseline for you to be fixed when you feel like it.

### Run higher rule level even if there are errors

If you achieved zero errors on level 2, congratulations to you! PHPStan now reports calls to unknown methods on all variables, or validates types in phpDocs, besides dozens of other checks. But it won’t tell you that you’re passing wrong argument types to a method until level 5!

So you’re missing out on real bugs that might get into production.

With the baseline you can for example run PHPStan on level 5, and export all reported errors. The effect is that the new code you write will be checked more strictly — barring any new bugs to get into production.

### Introduce custom rules and hold new code to a higher standard

One strategy to fight technical debt is to come up with best practices you want to follow and gradually apply them to the codebase and especially to new code you write.

With the baseline, you can enable [phpstan-strict-rules](https://github.com/phpstan/phpstan-strict-rules) or exquisite rules from the [ergebnis/phpstan-rules](https://github.com/ergebnis/phpstan-rules) package and have them applied only to new code. For example, if you choose to never extend any class again (because inheritance is evil and you should only use composition), you can enable this rule but don’t have to deal with all existing classes with parents right away.


PHP baseline format instead of NEON
------------------

If you choose a filename ending in `.php` passed to `--generate-baseline`, PHPStan will generate the baseline as PHP code instead of NEON:

```bash
vendor/bin/phpstan analyse --generate-baseline phpstan-baseline.php
```

You can include this file in your [configuration file](/config-reference):

```yaml
includes:
	- phpstan-baseline.php

parameters:
	# your usual configuration options
```

This might help with parsing performance and memory consumption in excessive baseline files that are megabytes in size. PHP code will be interpreted quicker than an equivalent .neon file.

Should _new_ errors be ignored through the baseline?
------------------

The baseline enables you to start using PHPStan on an existing codebase _as if_ it had no existing errors. From this point of view it can be seen as a necessary evil as fixing all errors up front can be an insurmountable task.

It's inevitable that some new errors will need to be ignored and it's tempting to simply re-generate the baseline to accomplish this. This has, however, the following disadvantages:

- **Growing the baseline with unresolvable errors**: The life goal of a baseline file is to not exist. By adding "unresolvable" ignores to the baseline this becomes an impossible task.
- **No line numbers**: When using inline ignore annotations (`/** @phpstan-ignore */`) you implicitly track the line number and therefore the location of the error. The baseline can only say that a certain number of errors instances occurred in a certain file.
- **No comments**: Inline annotations allow you to leave a comment to describe _why_ an error is ignored. This is often crucial and is not an option when using the baseline.
