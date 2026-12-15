# Food Delivery — Controller Commenting Standard

Short PHPDoc style for Food Delivery controllers. Adapted from taxi-food’s Scribe API docs for Inertia admin, store portal, and APIs. **Comments only — never change executable code when documenting.**

## Goals

- Make admin/store/API controllers skimmable in the IDE
- Keep a consistent `@group` taxonomy across Food Delivery
- Enhance existing PHPDoc; do not remove useful tags (`@return`, `@var`, `@param`, etc.)

## Class / trait docblock

```php
/**
 * @group Food-Admin-{Name}
 *
 * One-line purpose for admin panel.
 */
class ExampleController extends Controller
{
```

| Surface | `@group` prefix | Example |
|---------|-----------------|---------|
| Admin Inertia | `Food-Admin-` | `Food-Admin-Store-Payouts` |
| Store portal | `Food-Store-` | `Food-Store-Orders` |
| Public/driver/store/admin APIs | `Food-Api-` | `Food-Api-Cart` |
| User-web | `Food-User-Web-` | `Food-User-Web-Home` |
| Services | `Food-Service-` | `Food-Service-Cart` |
| Eloquent models | `Food-Model-` | `Food-Model-FoodStore` |
| Enums | `Food-Enum-` | `Food-Enum-Order-Status` |
| Console commands | `Food-Command-` | `Food-Command-Install` |
| User app Flutter | `Food-User-*` | `Food-User-Bloc` |
| Driver app Flutter | `Food-Driver-*` | `Food-Driver-Api` |
| Store app Flutter | `Food-Store-App-*` | `Food-Store-App-Auth-Bloc` |

Jobs: none in this module currently (`Jobs/` is not present under FoodDelivery).

- Use Title-Case-With-Hyphens after the prefix
- One blank line between `@group` and the purpose line
- Shared traits/concerns get their own `@group` (e.g. `Food-Admin-Uploaded-Documents`)

Store (`Food-Store-*`), Api (`Food-Api-*`), and User-web (`Food-User-Web-*`) controllers are documented. Examples: `Http/Controllers/Store/OrderController.php`, `Http/Controllers/Api/V1/Driver/FoodTripController.php`, `Http/Controllers/Api/V1/Store/OrderController.php`, `Http/Controllers/UserWeb/HomeController.php`, `Http/Controllers/UserWeb/CheckoutPageController.php`.

Flutter food features (user + driver apps) are documented — see **Flutter (DartDoc)** below.

## Constructor

If a constructor exists, document it:

```php
/**
 * ExampleController constructor.
 *
 * @param SomeService $service
 */
public function __construct(
    private readonly SomeService $service,
) {
}
```

## Public methods

Every public action gets a short PHPDoc describing the **page or endpoint**:

```php
/**
 * Paginated JSON list of payout methods with their fields.
 */
public function list(Request $request): JsonResponse
```

Prefer:

- “Render … page” for Inertia `Response` methods
- “Paginated list / Return / Create / Update / Toggle …” for JSON endpoints
- One or two sentences max
- For `Food-Api-*` endpoints, lean toward taxi Scribe tags when useful: optional `@queryParam` / `@bodyParam` / `@urlParam` for non-obvious inputs (skip full `@response` dumps unless needed)

## Private / protected helpers

Add a one-line docblock when the name alone is not enough:

```php
/** Normalize method/field labels to snake_case slugs for storage. */
private function formatFieldName(string $name): string
```

Skip trivial getters that already match the method name. Keep or extend existing `@return` / shape annotations.

## Abstract hooks in concerns

Document what implementors must provide:

```php
/** Eloquent model class for uploaded document rows. */
abstract protected function uploadedDocumentModel(): string;
```

## Do / don’t

| Do | Don’t |
|----|--------|
| Add/enhance PHPDoc only | Change logic, signatures, imports, or strings |
| Keep existing tags | Delete `@return`, `@var`, or `@param` |
| Match nearby Food-Admin style | Paste full Scribe `@bodyParam` / `@responseFile` into Inertia admin |
| Use `@group` for navigation | Invent unrelated group names per file |

## Checklist for a new controller

1. Class-level `@group Food-{Surface}-{Name}` + one-line purpose  
2. Constructor PHPDoc (if present)  
3. Short PHPDoc on every public method  
4. One-line on non-obvious private/protected helpers  
5. No executable code changes  

## Reference controllers

- Admin: `Http/Controllers/Admin/` (e.g. `StorePayoutController`, `CodSettlementController`, `Concerns/ManagesUploadedDocuments.php`)
- Store: `Http/Controllers/Store/` (e.g. `OrderController.php`, `DashboardController.php`)
- Api: `Http/Controllers/Api/V1/` (e.g. `Driver/FoodTripController.php`, `Store/OrderController.php`, `Admin/FoodOpsSnapshotController.php`)
- User-web: `Http/Controllers/UserWeb/` (e.g. `HomeController.php`, `CheckoutPageController.php`, `Concerns/RendersFoodCustomerPage.php`)

## Transformers, Services & Models

### Transformers (`Transformers/`)

Use Fractal/taxi-style PHPDoc with a Food Delivery group:

```php
/**
 * @group Food-Transformer-{Name}
 *
 * One-line: what payload this builds and who consumes it (admin / API / store).
 */
```

| Piece | What to document |
|-------|------------------|
| Class | `@group Food-Transformer-*` + one-line consumer purpose |
| `$defaultIncludes` / `$availableIncludes` | `@var array` (keep taxi wording if present) |
| `transform()` | Short purpose + `@param` + `@return array` (keep shape tags) |
| `include*` | One-line include purpose + `@param` / `@return` when useful |

Enhance existing tags; never remove them. Comments only — no logic changes.

### Services (`Services/`)

Use `@group Food-Service-{Name}` plus a one-line purpose (who calls it: admin / store / API / driver). Short PHPDoc on every public method; keep existing `@param` / `@return` shapes:

```php
/**
 * @group Food-Service-{Name}
 *
 * One-line: what this service does and who calls it.
 */
class ExampleService
{
    /**
     * What this public method does for its caller.
     *
     * @return array<string, mixed>
     */
    public function build(array $input = []): array
```

Remaining services under `Services/` are documented. Examples: `FoodCartService.php`, `FoodOrderService.php`, `FoodTripService.php`, `DriverCodSettlementService.php`, `StorePayoutService.php`, `MenuPricingService.php`.

### Models (`Models/`)

Use `@group Food-Model-{Name}` plus a one-line purpose. Document relationships, scopes, and helpers with one-liners when missing:

```php
/**
 * @group Food-Model-{Name}
 *
 * One-line purpose.
 */
class Example extends Model
{
    /** Related store branch. */
    public function store(): BelongsTo
```

Remaining models under `Models/` are documented. Examples: `FoodStore.php`, `FoodOrder.php`, `FoodCart.php`, `DriverCashLedger.php`, `FoodStorePayout.php`, `FoodCancellationPolicy.php`.

### Enums (`Enums/`)

Use `@group Food-Enum-{Name}` plus a one-line purpose. Document lifecycle cases when helpful; a short class purpose is enough when cases are self-explanatory. Short PHPDoc on public methods; keep existing `@return` tags:

```php
/**
 * @group Food-Enum-{Name}
 *
 * Purpose of this enum in food delivery.
 */
enum Example: string
{
    /** One-line case meaning when not obvious from the name. */
    case SomeCase = 'some_case';

    /**
     * @return list<string>
     */
    public static function values(): array
```

Examples: `Enums/FoodOrderStatus.php`, `Enums/FoodOrderType.php`, `Enums/FoodPaymentMethod.php`.

### Console commands (`Console/`)

Use `@group Food-Command-{Name}` plus what the Artisan command does / when it runs (cron/ops/install). Document `handle()` briefly; note signature purpose in the class doc when useful. Keep existing `$description` strings unchanged:

```php
/**
 * @group Food-Command-{Name}
 *
 * What this artisan command does / when it runs (cron/ops).
 */
class ExampleCommand extends Command
{
    /**
     * Brief description of handle().
     */
    public function handle(): int
```

Examples: `Console/InstallFoodDeliveryCommand.php`, `Console/CancelUnpaidFoodOrdersCommand.php`, `Console/ProcessStorePayoutsCommand.php`, `Console/SeedFoodDeliveryCatalogCommand.php`.

## Flutter (DartDoc)

Use `///` DartDoc (not PHPDoc) in the Flutter food modules. Prefix with `Food-User-` (customer app), `Food-Driver-` (driver app), or `Food-Store-App-` (merchant store app), then the layer:

```dart
/// Food-Driver-Api: HTTP client for driver food settings, trips, and COD settlement.
class FoodDriverApi {
  /// Fetch food-delivery opt-in / eligibility settings for the driver.
  Future<FoodDriverSettingsModel> getSettings() async {
```

| App | Prefix | Layers (examples) |
|-----|--------|-------------------|
| User | `Food-User-*` | `Food-User-Bloc`, `Food-User-Page`, `Food-User-Widget`, `Food-User-Util` |
| Driver | `Food-Driver-*` | `Food-Driver-Api`, `Food-Driver-Model`, `Food-Driver-Page`, `Food-Driver-Widget`, `Food-Driver-Util` |
| Store | `Food-Store-App-*` | `Food-Store-App-Auth-Bloc`, `Food-Store-App-Api`, `Food-Store-App-Page` |

- Document public classes and public APIs (methods / top-level helpers)
- Skip trivial private UI builders (`_buildHeader`, private `StatelessWidget` tiles, etc.)
- Keep existing DartDoc; comments only — no logic changes

Paths:

- User: `restart_user_new/lib/features/food_delivery/`
- Driver: `restart_driver_new/lib/features/food_delivery/`
- Store: `restart_store_new/lib/features/store/`
