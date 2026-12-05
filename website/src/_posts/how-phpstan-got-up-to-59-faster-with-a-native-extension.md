---
title: "How PHPStan Got Up to 59% Faster With a Native Extension"
date: 2026-12-05
tags: other
socialImage: /images/how-phpstan-got-up-to-59-faster-with-a-native-extension.png
---

A month ago I gave a talk at [Péhápkaři](https://pehapkari.cz/) about [PHPStan Turbo](/user-guide/turbo), the native PHP extension that makes PHPStan up to 59% faster. The [PHPStan 2.3 release post](/blog/phpstan-2-3-leap-in-performance) showed the results. The talk is about how I got there, and about the tricks that turned out to matter more than rewriting code in C++.

The talk was in Czech, but I translated the slides to English. Every slide also ends with a short summary of what I said, so you don't need the recording to follow along:

1. **Where we are**: from 60 seconds to 20 seconds in pure PHP, and Turbo on top of that, already in your `vendor/` after `composer require`. How to tell it's running, and what to do when it isn't.
2. **Why native code is faster, and when it isn't**: every jump between PHP and native code costs something, so once you're in C++, you'd better stay there and do more work.
3. **Shadowed classes**: PHP stays the source of truth, and the C++ is an equivalent rewrite that Claude writes, because I don't know C++.
4. **What native code unlocked besides speed**: forking processes instead of spawning them, even from the PHAR, restarting PHPStan with OPcache turned on, and dropping type checks PHPStan already verified.
5. **Shadowing the whole engine**: 354 classes and over 200 thousand lines of vibecoded C++, and why I hesitated whether to release it at all.
6. **Shrinking the binaries**, and [Rector](https://github.com/rectorphp/rector/releases/tag/2.8.0) getting three times faster for free.

<iframe src="https://ondrejmirtes.github.io/phpstan-turbo-pehapkari/en/#/1" title="Slides: PHPStan Turbo" class="block w-full aspect-video mb-6 rounded-lg border border-gray-300" allow="fullscreen; screen-wake-lock" allowfullscreen loading="lazy"></iframe>

Click into the slides and use the arrow keys, or the controls in their bottom left corner, which also go fullscreen. They're also available [on their own page](https://ondrejmirtes.github.io/phpstan-turbo-pehapkari/en/), and the [Czech original](https://ondrejmirtes.github.io/phpstan-turbo-pehapkari/) too.

If you only want to make sure your project gets the speedup, [the fourth slide](https://ondrejmirtes.github.io/phpstan-turbo-pehapkari/en/#/4) shows how to check that Turbo is running. [The user guide](/user-guide/turbo) has the rest.
