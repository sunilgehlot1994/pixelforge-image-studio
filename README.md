# Framecraft · Pixelforge image studio

A small Laravel, Vue, and Inertia app for the PromptEdit Senior Product Engineer assessment. It lets signed-in users submit image generations to Pixelforge, see live status, and review the estimate and final charge.

## Local setup

Requirements: PHP 8.3+, Composer, Node.js 20+, and a database (SQLite works locally; PostgreSQL is recommended for deployment).

```sh
composer install
cp .env.example .env
php artisan key:generate
npm install
php artisan migrate
npm run dev
```

Set `PIXELFORGE_API_KEY` and `PIXELFORGE_WEBHOOK_SECRET` in `.env`. Create one Pixelforge key for local development and a different one for the deployed app. Never commit `.env` or provider secrets.

Run the Laravel server in another terminal:

```sh
php artisan serve
```

Pixelforge requires a public webhook URL. Expose the local server through a tunnel and set that URL in the Pixelforge dashboard to `https://YOUR-TUNNEL/webhooks/pixelforge`. For the deployed app, use `https://YOUR-DOMAIN/webhooks/pixelforge`.

## Money and event handling

- Provider rates are fetched from Pixelforge and saved with each generation.
- Provider costs use integer nanodollars; the 25% markup is represented as integer picodollars so the multiplier stays exact.
- Estimates use the published text-token variance and the midpoint of the quality's reasoning range. Final charges use actual token usage.
- Failed generations receive a zero charge.
- Provider submissions use a UUID as the Pixelforge idempotency key and as local metadata, including when a webhook arrives before the create request returns.
- Webhook signatures are checked against the raw body and a five-minute timestamp window. Event IDs are unique, and terminal statuses cannot regress.

## Assessment scenarios

Try Pixelforge prompts containing `[succeed]`, `[fail]`, `[slow]`, and `[duplicate]`. The provider also documents `[blocked]` and `[overloaded]` for submission rejection handling.

## Deployment

Configure the app environment, PostgreSQL connection, app key, Pixelforge API key, and webhook secret. Run migrations during deploy and serve the Laravel app with its frontend assets built using `npm run build`. Ensure the public URL uses HTTPS.
