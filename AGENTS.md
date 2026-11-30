# Saving Quote

Laravel package let user save quote progress, get emailed link, reopen quote later. Consumer apps (`gbli-events/backend`, `gatherguard/backend`) install from GitHub VCS. `gbli-events` pin exact version: release = tag `vX.Y.Z` + bump pin in consumer.

`README.md` is public API doc for consumers (endpoints, validation, config keys). Change endpoint, validation, or config = update `README.md` same commit.

## Request flow

`routes/api.php` → `QuoteProgressController` → `QuoteProgressService` → `QuoteProgress` model.

Package own no business rules. Consumer app plug in two classes by config, bound in `SavingQuoteServiceProvider`:

- `validator`: `QuoteProgressValidationRules`. Controller call `transformData()` then `rules()` on create and on GET. GET re-validate stored data: old quote fail new rules → 422.
- `mailable`: `QuoteProgressAwareMailable`. Service queue it to `email` + `additionalEmails` after save.

GET response put `additional_emails` column back into `data.additionalEmails` (`QuoteResource`).

## Migrations

Service provider auto-load `database/migrations`; consumers run `php artisan migrate` on upgrade. Shipped migration already ran in consumer DBs: schema change = new migration file, never edit old one.

## Commands

Run inside app container at `/workspace/saving-quote`:

- `vendor/bin/phpunit`
- `vendor/bin/pint --test`
- `vendor/bin/phpstan` (level 8 on `src`, Larastan)

`composer.lock` and `vendor/` gitignored. "Composer detected issues in your platform" error = `vendor/` built on different PHP. Run `composer update` in container.

## Tests and CI

Testbench + SQLite in-memory. `tests/SavingQuoteTestCase.php` mock `QuoteProgressValidationRules`; tests needing mail use `Mail::fake()`.

`GoldenBaselineTest` compare consumer-visible behaviour (HTTP bodies, routes, schema, config) to JSON snapshot in `tests/Feature/__snapshots__/` (`spatie/phpunit-snapshot-assertions`). Red after intended change: run `UPDATE_SNAPSHOTS=true vendor/bin/phpunit`, review snapshot diff in PR. CI set `CREATE_SNAPSHOTS=false`: missing snapshot fail, not pass.

CI run PHPUnit with both `--prefer-lowest` and `--prefer-stable`. Code must work on lowest versions `composer.json` allow. On PRs, CI run Pint, push fix commit — pull before push again.
