# Application tests

The application test suite runs with PHPUnit 10 and CodeIgniter's SQLite in-memory test connection. Install the project dependencies first:

```sh
composer install
```

Run all tests without requiring a local coverage extension:

```sh
composer test
```

Generate coverage reports when PCOV or Xdebug is available:

```sh
composer test:coverage
```

PHPUnit writes JUnit, testdox, Clover, and HTML coverage reports under `build/logs/`. CI installs PCOV and runs the coverage command on PHP 8.2 and PHP 8.5.

A focused test can be run with PHPUnit, for example:

```sh
vendor/bin/phpunit tests/unit/SpreadsheetReaderTest.php
```

Tests that depend on MySQL-specific SQL should be run against the production database engine separately; the default automated suite intentionally uses SQLite in memory and does not validate MySQL-only query behavior.
