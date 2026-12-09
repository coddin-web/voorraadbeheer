# Project rules

- Prefer dependency injection (constructor injection, method injection in jobs, container resolution in Filament closures) over manual instantiation or static calls.
- Run every PHP, Composer, npm and artisan command through DDEV: `ddev composer …`, `ddev artisan …`, `ddev npm …`.
- Run `ddev cc` (phpcs and PHPStan) and `ddev composer test` before you finish. Both must pass, and the PHPStan baseline stays empty.
- Follow the conventions in `docs/conventies.md`. Every example there has exactly one reference file in the codebase; copy its structure.
- Tests use PHPUnit (not Pest): `final class XTest extends TestCase`, snake_case `test_` methods and `#[CoversClass]` attributes on every test class.
- `architecture.mmd` describes the execution flow. Update it when you add or change an event, listener, job, scheduled command or anything else that changes the order of execution.
- Every new user-facing string goes through `__('English key')` and gets a Dutch translation in `lang/nl.json`.
- Never wipe the database except through the documented setup (`ddev composer run setup` on a fresh project).
