# Framecraft · Pixelforge image studio

A Laravel 13, Vue 3, and Inertia application for the PromptEdit Senior Product Engineer assessment. Signed-in users can submit image generations to Pixelforge, watch status updates, and compare estimated and final charges.

## What the app does

- Authenticated studio for prompt, size, quality, and up to four reference image URLs.
- Pixelforge pricing lookup and per-request price snapshots.
- Exact integer-based estimates and final charges. Provider rates are dollar strings converted to integer nanodollars; the 25% markup is represented in integer picodollars. No floating-point arithmetic is used for money.
- UUID-based idempotent submissions, async generation history, webhook updates, duplicate event handling, and status polling fallback.
- HMAC-SHA256 webhook verification over the raw request body with a five-minute timestamp window.
- Terminal generation states cannot be reverted by delayed webhook events; failed jobs receive no charge.

## Stack and installed packages

### Application dependencies

| Package | Why it is used |
| --- | --- |
| `laravel/framework` | Routing, validation, Eloquent, migrations, sessions, queues, HTTP client, and the application container. |
| `inertiajs/inertia-laravel` | Connects Laravel routes/controllers to the Vue single-page interface. |
| `shamaseen/laravel-repositories` | Provides the repository base used to keep generation queries and persistence behind a domain repository. |
| `vue` and `@inertiajs/vue3` | Reactive studio UI and Inertia page rendering. |
| `tailwindcss` and `@tailwindcss/vite` | Utility styling integrated into the Vite frontend build. |
| `laravel-vite-plugin`, `vite`, `@vitejs/plugin-vue` | Development server and production asset compilation. |
| `concurrently` | Fallback process runner used by Laravel's `artisan dev` command on Windows. |
| `@laravel/multiplex` (optional) | Laravel's terminal multiplexer for `artisan dev` on macOS/Linux, with separate, searchable output. It requires Node.js 22.13+. |
| `laravel/tinker` | Interactive Laravel shell for local development. |

### Development and quality dependencies

| Package | Why it is used |
| --- | --- |
| `phpunit/phpunit` | Unit and feature tests; Laravel's test runner uses PHPUnit. |
| `friendsofphp/php-cs-fixer` | Applies and checks a consistent PHP coding style. It replaces Pint here so the project has one formatter. |
| `larastan/larastan` | PHPStan analysis with Laravel-aware types and framework integration. |
| `rector/rector` | Automated PHP refactoring and modernization checks. |
| `driftingly/rector-laravel` | Laravel-specific Rector rules. |
| `fakerphp/faker` and `mockery/mockery` | Test data generation and mock objects. |
| `nunomaduro/collision` | Readable CLI error output for Artisan and tests. |
| `laravel/pail` | Local log tailing. |
| `laravel/pao` | Makes PHPUnit, PHPStan, Rector, and Artisan output more concise in supported agent environments. |

Exact dependency versions are recorded in `composer.lock` and `package-lock.json`.

## Application structure

The code follows Laravel's standard application layout: request handling is in `app/Http`, persistence models in `app/Models`, service integrations and money logic in `app/Services`, database migrations in `database`, and route declarations in `routes`.

Generation persistence is handled by `App\Repositories\GenerationRepository`, which extends the package's `AbstractRepository<TModel>` base and declares `getModelClass()` for its Eloquent model. It owns the generation queries shared by the studio and webhook handlers. `Generation` uses the matching criteriable model base. Laravel's own structure guide allows applications to organize classes as needed; it does not require a repository layer. The repository is useful here because generation state is updated through both HTTP requests and asynchronous webhooks.

See [Laravel directory structure](https://laravel.com/docs/13.x/structure) and [Laravel testing](https://laravel.com/docs/13.x/testing).

## Requirements

- PHP 8.4.1 or newer with SQLite or PostgreSQL support. PHP 8.4 is used by CI and is required by the locked Symfony 8.2 dependencies.
- Composer 2.
- Node.js 20.19+ or 22.13+ and npm (`@laravel/multiplex` needs 22.13+ for `php artisan dev`).
- A Pixelforge account and API key.

## Local setup

```sh
composer install
cp .env.example .env
php artisan key:generate
npm install
php artisan migrate
npm run dev
```

In a second terminal, start Laravel:

```sh
php artisan serve
```

### Pixelforge environments

Create a separate API key in the [Pixelforge dashboard](https://pixelforge.promptedit.dev/api-keys) for each environment. Configure each key's webhook URL in the dashboard and use the signing secret associated with that same key.

| Environment | Webhook URL | Where to store credentials |
| --- | --- | --- |
| Local | `https://YOUR-TUNNEL/webhooks/pixelforge` | Local `.env` |
| Railway | `https://pixelforge-image-studio-production.up.railway.app/webhooks/pixelforge` | Railway service variables |

Set `PIXELFORGE_API_KEY` and `PIXELFORGE_WEBHOOK_SECRET` in each environment. Expose the local server with a secure tunnel for local webhook deliveries and update the local key's URL when the tunnel changes. Keep `.env` private and never commit credentials. Pixelforge reports usage separately for each key, so keep the production key exclusive to the deployed app.

## Quality checks and tests

Run the same PHP checks used in GitHub Actions:

```sh
composer format:check
composer analyse
composer refactor:check
composer test
npm run build
```

To apply PHP-CS-Fixer formatting locally, run `composer format`. To run all PHP checks together, run `composer quality`.

GitHub Actions runs separate PHP quality, PHPUnit, and frontend jobs on pull requests targeting `main` and on pushes to `main`. PHP jobs use PHP 8.4 and SQLite; the frontend job installs the locked npm dependencies and builds production assets. CI does not need Pixelforge credentials because tests use the local test environment.

Tests are organized into `tests/Unit` for isolated calculations and `tests/Feature` for flows that use Laravel's HTTP, database, and framework services. Laravel recommends favoring feature tests for confidence across cooperating components.

## Assessment scenarios

Try prompts containing `[succeed]`, `[fail]`, `[slow]`, and `[duplicate]`. Pixelforge also documents `[blocked]` and `[overloaded]` for rejection handling.

`tests/Feature/PixelforgeScenarioTest.php` simulates provider responses and signed webhook deliveries. It checks rejection costs and retry timing, slow state transitions, failed generations, duplicate deliveries, and late processing events. Run it with `php artisan test --filter=PixelforgeScenarioTest`. These tests use HTTP fakes and do not verify live delivery. For a live check, submit the keywords in the studio and inspect delivery attempts in Pixelforge's webhook dashboard.

## Deployment

Configure `APP_KEY`, a PostgreSQL connection, the Pixelforge API key, and webhook secret in the host's secret manager. Build frontend assets with `npm ci && npm run build`, run `php artisan migrate --force` during release, and serve the app over HTTPS. Configure the deployed Pixelforge key to send webhooks to the public `/webhooks/pixelforge` route.

## Credits and admin reporting

Users can add $10 of simulated credits in the studio. The server reserves the maximum estimated charge before submission, settles the actual charge on success and releases the reservation on failure. Run migrations after updating the app.

To grant an existing, verified operator access to the admin report, run `php artisan app:grant-admin operator@example.com` on the server. The report at `/admin/report` compares local daily costs with `GET /v1/usage` for the configured Pixelforge key. Use separate keys per environment.

### Grant admin access on Railway

Register an account on the deployed app first. Install the Railway CLI and log in from your local terminal, then link the project.

```sh
railway login
railway link
railway status
```

Select the production environment and the application service. If you need a dedicated SSH key, create one locally and register its public key with Railway. Choose a new filename if this one already exists, and set a passphrase when prompted.

```sh
ssh-keygen -t ed25519 -C "framecraft-railway" -f ~/.ssh/id_ed25519_framecraft
railway ssh keys add --key ~/.ssh/id_ed25519_framecraft.pub --name "framecraft-railway"
```

Connect to the deployed application container, adjusting the service name if needed.

```sh
railway ssh --service pixelforge-image-studio --environment production -i ~/.ssh/id_ed25519_framecraft
```

Inside the container, run migrations if they have not already run, then grant access to the email registered on the deployed app.

```sh
php artisan migrate --force
php artisan app:grant-admin operator@example.com
exit
```

Sign in with that account and open `/admin/report`. The grant is stored in the production database. Keep private SSH keys and credentials out of the repository.
