# Tests

Every change to this module has to be covered by a test - either a unit test or an integration
test. A bug fix comes with a regression test that fails without the fix.

The setup follows the FrontendForms module (PHPUnit 11, `composer test` runs everything), but the
tests are split into two folders, because a large part of this module only works inside a running
ProcessWire instance.

## Structure

```
tests/
├── Unit/          Pure PHP tests without ProcessWire (namespace FrontendLoginRegister\Tests\Unit)
└── Integration/   Tests against a real ProcessWire installation (namespace FrontendLoginRegister\Tests\Integration)
    ├── bootstrap.php           Boots ProcessWire (path from PW_ROOT_PATH or pw-root.php)
    ├── IntegrationTestCase.php Base class - skips all tests if no ProcessWire install is configured
    ├── pw-root.php.dist        Copy to pw-root.php (gitignored) and set the path of your local site
    └── *Harness.php            Small subclasses that expose protected methods to the tests
```

## Which kind of test?

- **Unit test** (`tests/Unit/`): for pure logic. Move the logic into a class in `helpers/`
  (no `wire()`, no `$this->` from ProcessWire, no ProcessWire classes) and test it there.
  Load the helper with `require_once` at the top of the test, like the existing tests do.
- **Integration test** (`tests/Integration/`): for everything that needs the database, the
  module configuration or real `User`/`Page` objects. Extend `IntegrationTestCase`.

## Rules for integration tests

- They run against a real database. Point `pw-root.php` to a local development site, never to
  production.
- Create your own test users/pages (fe with the prefix `flr-integration-test-`) and delete them
  in `tearDown()`.
- Never call methods that work on all users of the site (fe the LazyCron jobs `remindAccount()`
  and `deleteAccount()`). Test the per-user methods they delegate to instead.
- Never send real mails. Intercept them with a hook on `WireMail::send` (see
  `AccountCleanupIntegrationTest::interceptMails()`).
- Do not construct page classes whose constructor redirects (fe `ActivationPage` without a query
  string). Use a harness that extends `FrontendLoginRegisterPages` or a page class without redirect.

## Running the tests

```
cd site/modules/FrontendLoginRegister
composer install
composer test               # all suites
composer test:unit          # unit tests only
composer test:integration   # integration tests only
```
