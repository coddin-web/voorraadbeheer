# PHPUnit

- This project uses PHPUnit. Create tests with `ddev artisan make:test --phpunit {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Every test class is `final`, extends `Tests\TestCase` and has `#[CoversClass(...)]` attributes; the suite must report 0 risky tests.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `ddev artisan test --compact`.
- Rerun a test after each change to it.
- Run the full suite with `ddev composer test`.
