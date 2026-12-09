# Conventies

Elke conventie heeft precies één voorbeeld in de codebase. Kopieer de opbouw van dat bestand.

## Waar staat wat

| Concept | Locatie en naamgeving | Voorbeeld |
|---------|-----------------------|-----------|
| Actie / use case | `app/Services/<Domein>/<WerkwoordZelfstandignaamwoord>.php`, `final`, één publieke `handle()` | [MarkVehicleAsSold](../app/Services/Vehicles/MarkVehicleAsSold.php) |
| Contract (interface) | `app/Interfaces/<Naam>Interface.php` | [FuelPriceProviderInterface](../app/Interfaces/FuelPriceProviderInterface.php) |
| Externe service | `app/Services/<Service>/<Service>Client.php` | [FuelWatchClient](../app/Services/FuelPrices/FuelWatchClient.php) |
| Service-exceptie | `app/Services/<Service>/Exceptions/`, statische named constructors | [FuelWatchException](../app/Services/FuelPrices/Exceptions/FuelWatchException.php) |
| Binding | `AppServiceProvider::register()`, met een regel commentaar waarom | [AppServiceProvider](../app/Providers/AppServiceProvider.php) |
| DTO | `app/Data/<Naam>Data.php`, extends `Spatie\LaravelData\Data`, `fromResponse()` | [FuelPriceData](../app/Data/FuelPriceData.php) |
| Job | `app/Jobs/<Naam>Job.php`: `$tries`, `backoff()`, `failed()` | [FlagStaleVehiclesJob](../app/Jobs/FlagStaleVehiclesJob.php) |
| Artisan-command | `app/Console/Commands/<Naam>Command.php`, signature `domein:werkwoord-zelfstandignaamwoord` | [FlagStaleVehiclesCommand](../app/Console/Commands/FlagStaleVehiclesCommand.php) |
| Scheduling | `routes/console.php`, elke regel met commentaar over de timing | [console.php](../routes/console.php) |
| Event | `app/Events/<Naam>Event.php`, readonly publieke properties | [VehicleSoldEvent](../app/Events/VehicleSoldEvent.php) |
| Listener | `app/Listeners/<Naam>Listener.php`, automatisch gevonden (geen `$listen`) | [LogVehicleSoldListener](../app/Listeners/LogVehicleSoldListener.php) |
| Logger | `app/Services/Loggers/<Domein>Logger.php` met eigen kanaal in `config/logging.php` | [VehicleLogger](../app/Services/Loggers/VehicleLogger.php) |
| Policy | `app/Policies/<Model>Policy.php`, Filament dwingt hem automatisch af | [VehiclePolicy](../app/Policies/VehiclePolicy.php) |
| Helper | `app/Helpers/` | [AuthHelper](../app/Helpers/AuthHelper.php) |
| Enum | `app/Enums/`, string-backed, implementeert `HasLabel` | [VehicleStatus](../app/Enums/VehicleStatus.php) |
| App-brede exceptie | `app/Exceptions/` | [VehicleAlreadySoldException](../app/Exceptions/VehicleAlreadySoldException.php) |
| Model | `casts()`, `$fillable`, `@property`-blok, `#[Scope]` | [Vehicle](../app/Models/Vehicle.php) |
| Filament-resource | `Resources/<Meervoud>/` met `Pages/`, `Schemas/`, `Tables/` | [Vehicles](../app/Filament/Resources/Vehicles/VehicleResource.php) |
| Alleen-lezen resource | alleen `index` en `view`, met een infolist | [Lots](../app/Filament/Resources/Lots/LotResource.php) |
| Instellingen | `Filament/Clusters/Settings/`, alleen voor beheerders | [SettingsCluster](../app/Filament/Clusters/Settings/SettingsCluster.php) |
| Widget | `app/Filament/Widgets/`, dependencies via `boot()` | [FuelPricesWidget](../app/Filament/Widgets/FuelPricesWidget.php) |
| Test | `tests/Feature/<Onderwerp>Test.php`, fixtures in `tests/Fixtures/<Service>/` | [FuelWatchClientTest](../tests/Feature/FuelWatchClientTest.php) |

## Autorisatie

Rechten op voertuigen staan in `VehiclePolicy`; Filament leest die policy zelf, dus resources hebben geen eigen `canX()`-methodes. De enige uitzondering is het instellingencluster: `SettingsCluster::canAccess()` laat alleen beheerders toe, en `BranchResource::canAccess()` vraagt dat aan het cluster.

## Codestijl

- `declare(strict_types=1);` in elk bestand onder `app/`, `database/` en `tests/`.
- Klassen zijn `final`, behalve Filament-resources, -pages, -schema's en -tables.
- Dependencies via constructor property promotion met `private readonly`; `) {` en `}` op aparte regels.
- Trailing commas in elke meerregelige aanroep, array en parameterlijst; één argument per regel.
- Overal expliciete return types; PHPDoc-generics en array shapes waar PHPStan ze nodig heeft.
- Native functies met backslash in namespaces: `\sprintf`, `\is_string`, `\array_key_exists`.
- Verboden: `isset`, `empty`, `is_null`, `sizeof` en Yoda-condities. Gebruik `\array_key_exists`, `=== null`, `=== ''` en `count`.
- Altijd accolades, ook bij een `if` van één regel.
- Geen inline commentaar; een korte PHPDoc legt in hele zinnen uit *waarom*.
- Dependency injection in plaats van `new` of facades in domeinklassen. Uitzonderingen: `Http`, `Config` en `Log`.
- Config lezen met getypeerde accessors (`Config::string()`, `Config::integer()`); `env()` alleen in `config/*.php`.
- Elke zichtbare tekst via `__('English key')`, met een Nederlandse vertaling in `lang/nl.json`.
- `Model::query()` in plaats van `DB::`; scopes met het `#[Scope]`-attribuut.
- Bedragen in centen (`*_cents`), in formulieren in euro's.

## Tests

- PHPUnit: `final class XTest extends TestCase`, `use RefreshDatabase;` als de database meedoet.
- Methodes in snake_case die met `test_` beginnen en gedrag beschrijven.
- Elke testklasse heeft `#[CoversClass(...)]`; de suite meldt 0 risky tests.
- Factories met states (`->sold()`, `->stale()`, `->admin()`), nooit handmatige inserts.
- Uitgaande HTTP-verzoeken zijn in tests geblokkeerd (`Http::preventStrayRequests()`); gebruik `Http::fake()`.
