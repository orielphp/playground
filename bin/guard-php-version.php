<?php

declare(strict_types=1);

/*
 * Refuse to run the toolchain under a PHP older than the app's own floor. A tool that cannot parse
 * a file is not checking it: Pint records a per-file parse error for an 8.4 construct and
 * continues, so under an older PHP those files are skipped and a violation inside one goes
 * unreported.
 */

const REQUIRED_PHP_VERSION_ID = 80500;

if (PHP_VERSION_ID >= REQUIRED_PHP_VERSION_ID) {
    exit(0);
}

$message = <<<'TXT'

  This app requires PHP 8.5, but the toolchain is running under PHP %s.

  A tool that cannot parse a file is not checking it: Pint skips every file
  using an 8.4+ construct and reports only a parse error, so violations in
  those files go unreported.

  Run the tools under PHP 8.5 instead, for example:

      php8.5 vendor/bin/pint
      php8.5 vendor/bin/phpstan analyse --memory-limit=1G
      php8.5 artisan test

  or point this shell's `php` at 8.5 before invoking composer.


TXT;

fwrite(STDERR, sprintf($message, PHP_VERSION));

exit(1);
