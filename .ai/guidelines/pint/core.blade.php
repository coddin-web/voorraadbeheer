# Code style

- phpcs (`phpcs_codestyle.xml`) is the leading style check; Pint is configured not to conflict with it.
- If you have modified any PHP files, run `ddev composer phpcs-fix` and `ddev exec vendor/bin/pint --dirty`, then `ddev cc` to confirm phpcs and PHPStan pass.
