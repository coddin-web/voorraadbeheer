# Voorraadbeheer

Beheer van de autovoorraad van drie vestigingen, gebouwd met Laravel 13 en Filament 5. Voor assesment van kandidaten.

## Vereisten

- [DDEV](https://ddev.com) en een draaiende Docker-provider (OrbStack, Docker Desktop of Colima).
- Lokaal PHP, Composer of Node is niet nodig: alle commando's lopen via `ddev`.

## Starten

```bash
ddev start
ddev composer run setup
ddev launch
```

De applicatie draait op https://voorraadbeheer.ddev.site.

## Testaccounts

Alle accounts hebben het wachtwoord `password`. Lokaal staan er op het inlogscherm knoppen om direct als een van deze gebruikers in te loggen.

| Rol | E-mail | Vestiging |
|-----|--------|-----------|
| Beheerder | `admin@voorraadbeheer.test` | alle |
| Manager | `manager@voorraadbeheer.test` | Vestiging Midden |
| Verkoper | `verkoper@voorraadbeheer.test` | Vestiging Midden |

## Tests en controles

```bash
ddev composer test       # PHPUnit
ddev cc                  # phpcs en PHPStan (level 9)
ddev composer pint       # Pint
ddev composer checkup    # alles hierboven
```

## Queue, scheduler en logs

- De queue-worker draait automatisch in DDEV. Na codewijzigingen: `ddev restart`, zodat de worker de nieuwe code laadt.
- Scheduler: `ddev artisan schedule:list` toont de taken, `ddev artisan schedule:run` voert de taken uit die nu aan de beurt zijn.
- Logs staan in `storage/logs/`. Live meekijken kan met `ddev artisan pail`.

## Conventies

Zie `docs/conventies.md`, `AGENTS.md` en `architecture.mmd`.
