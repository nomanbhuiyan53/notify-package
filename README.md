# Bytezoro Notify

A Laravel package for sending **email, in-app, SMS, and push notifications**. Choose SMS and push providers from a settings panel or API. Provider credentials are encrypted before they are stored in the database.

## Table of contents

- [Requirements](#requirements)
- [Install and setup](#install-and-setup)
- [Send your first notification](#send-your-first-notification)
- [Choose notification channels](#choose-notification-channels)
- [Configure SMS and push providers](#configure-sms-and-push-providers)
- [Provider settings API](#provider-settings-api)
- [In-app notifications API](#in-app-notifications-api)
- [Tenant-based projects](#tenant-based-projects)
- [Configuration and troubleshooting](#configuration-and-troubleshooting)

## Requirements

- PHP 8.2+
- Laravel 10, 11, 12, or 13

## Install and setup

### 1. Install the package

```bash
composer require bytezoro/bytezoro-notify
```

Laravel discovers the package service provider automatically.

### 2. Run the setup wizard

```bash
php artisan bytezoro-notify:install
```

The wizard will ask you to:

1. Choose single-tenant or tenant-based mode. For tenant-based apps, provide a class that resolves the current tenant.
2. Choose an SMS provider: Twilio, Vonage, SSL Wireless, or configure one later.
3. Choose a push provider: Firebase FCM, OneSignal, Pusher Beams, or configure one later.
4. Choose whether to run the database migrations.

When prompted for a tenant resolver, enter its fully qualified class name, such as `App\Notifications\CurrentTenantResolver`. After setup, open `/notification-settings` to enter provider credentials. To configure providers from your frontend, see the [Provider settings API](#provider-settings-api).

> **Admin access:** The settings panel and settings API are protected by the `can:manage-notification-settings` ability by default. Define an admin check in your app's `AppServiceProvider::boot()`:
>
> ```php
> use Illuminate\Support\Facades\Gate;
>
> Gate::define('manage-notification-settings', fn ($user) => (bool) $user->is_admin);
> ```
>
> Replace `is_admin` with your own role or permission check if your user model uses a different authorization scheme. Do not expose the settings routes in production without admin authorization.

The package uses Laravel's standard `notifications` table for in-app notifications and creates a `notification_provider_settings` table for provider credentials. If the `notifications` table already exists, the package will not recreate it. Make sure your app has an `APP_KEY` in `.env`; Laravel uses it to encrypt saved credentials.

### Optionally publish the package config

Publish the config file to customize middleware, route prefixes, or default channels:

```bash
php artisan vendor:publish --tag=notifications-config
```

Then edit `config/notifications.php`. The setup wizard's tenancy mode and provider selections are stored in `config/bytezoro-notify.php`.

## Send your first notification

The recipient model must use Laravel's `Notifiable` trait. The User model typically already includes it.

```php
use Bytezoro\Notify\Facades\Notify;
use Bytezoro\Notify\NotificationMessage;

Notify::send(
    $user,
    NotificationMessage::make('Your order has shipped')
        ->body('Your order is on its way.')
        ->url('https://example.com/orders/123')
        ->data(['order_id' => 123])
        ->channels('in-app'),
);
```

### Send through one channel

```php
->channels('sms')
```

This sends through SMS only. To use multiple channels, list each one:

```php
->channels('mail', 'in-app', 'sms', 'push')
```

This sends through all four channels. If `channels()` is omitted, the default is `in-app` only.

You can also use Laravel's standard notification syntax instead of `Notify::send()`:

```php
$user->notify(
    NotificationMessage::make('Welcome')
        ->body('Your account has been created.')
        ->channels('mail', 'in-app'),
);
```

To send the same notification to multiple users:

```php
Notify::send([$userA, $userB], $message);
```

### Queueing and channel overrides

Queue a notification explicitly, or force synchronous delivery:

```php
Notify::queue($user, $message->onQueue('notifications'));
// Or use $message->queued() with $user->notify(...)
Notify::sendNow($user, $message);
```

You can also customize per-channel content on `NotificationMessage`:

```php
NotificationMessage::make('Order shipped')
    ->body('Your order #123 is on its way.')
    ->smsBody('Order #123 shipped.')
    ->mailSubject('Order #123 Update')
    ->mailAction('Track order', 'https://example.com/orders/123')
    ->push(['sound' => 'default'])
    ->channels('mail', 'in-app', 'sms', 'push');
```

Standard Laravel `Notification` classes can also use `'sms'` and `'push'` channels by defining `toSms($notifiable)` or `toPush($notifiable)` (falling back to `toArray($notifiable)`).

## Choose notification channels

| Channel | What it does | What to configure |
|---|---|---|
| `mail` | Sends email through Laravel's mail system | Laravel mail config and the user's email address |
| `in-app` | Stores the notification for the frontend to retrieve through the API | The `Notifiable` trait on the user model |
| `sms` | Sends through the selected SMS provider | Provider credentials and `routeNotificationForSms()` |
| `push` | Sends through the selected push provider | Provider credentials and `routeNotificationForPush()` |

Example recipient routes on your User model:

```php
public function routeNotificationForSms(): ?string
{
    return $this->phone_number;
}

public function routeNotificationForPush(): ?string
{
    return $this->push_subscription_id;
}
```

For push, return the device token, subscription ID, or Pusher Beams interest expected by your provider. You can also return an array of recipients.

## Configure SMS and push providers

Supported providers:

- **SMS:** Twilio, Vonage, SSL Wireless
- **Push:** Firebase FCM, OneSignal, Pusher Beams

Add provider credentials in either of these ways:

1. Open `/notification-settings` in a browser and fill in the form.
2. Use the [Provider settings API](#provider-settings-api) from your admin-authenticated frontend.

Credentials saved through the panel or API are encrypted with Laravel before being stored in the database. The API never returns secret values; it only reports whether a credential is configured. When changing a channel's provider, provide the new provider's credentials.

## Provider settings API

The default base path is `/api/notification-settings`. Its middleware is `api`, `auth`, and `can:manage-notification-settings`.

| Method | Path | Purpose |
|---|---|---|
| `GET` | `/api/notification-settings` | Lists providers and credential status; does not return secrets |
| `PUT` | `/api/notification-settings/sms` | Saves the SMS provider and credentials |
| `PUT` | `/api/notification-settings/push` | Saves the push provider and credentials |
| `DELETE` | `/api/notification-settings/sms` | Removes the SMS settings |
| `DELETE` | `/api/notification-settings/push` | Removes the push settings |

Example request body for Twilio:

```json
{
  "provider": "twilio",
  "credentials": {
    "account_sid": "AC...",
    "auth_token": "your-secret",
    "from": "+15551234567"
  }
}
```

Use the following credential keys for other providers:

| Provider | Credential keys |
|---|---|
| Vonage | `api_key`, `api_secret`, `from` |
| SSL Wireless | `api_token`, `sid` (optional: `sender_id`, `endpoint`) |
| Firebase FCM | `service_account` — a service account JSON string |
| OneSignal | `app_id`, `api_key` |
| Pusher Beams | `instance_id`, `secret_key` |

### Change API authentication middleware

If your app uses `auth:sanctum`, publish the config and update the settings API middleware:

```php
'settings' => [
    'api' => [
        'middleware' => ['api', 'auth:sanctum', 'can:manage-notification-settings'],
    ],
],
```

Set `notifications.settings.api.enabled` to `false` to disable the settings API. Set `notifications.settings.web.enabled` to `false` to disable the web panel.

## In-app notifications API

Use these default endpoints to display notifications for the signed-in user in your frontend:

| Method | Path | Purpose |
|---|---|---|
| `GET` | `/api/notifications?per_page=20` | Returns a paginated list (supports `?status=unread|read` or `?unread=1`) and `unread_count` |
| `GET` | `/api/notifications/unread-count` | Returns `{ "unread_count": ... }` for the signed-in user |
| `PATCH` | `/api/notifications/{id}/read` | Marks one notification as read |
| `PATCH` | `/api/notifications/{id}/unread` | Marks one notification as unread |
| `PATCH` | `/api/notifications/read-all` | Marks all of the user's unread notifications as read |
| `DELETE` | `/api/notifications/{id}` | Deletes one notification |
| `DELETE` | `/api/notifications` | Deletes all notifications (pass `?status=read` to delete only read ones) |

The API only returns notifications belonging to the authenticated user; a user cannot mark another user's notification as read. Requests must use your app's configured authentication. The default middleware is `api` and `auth`. For Sanctum, publish the config and set `notifications.api.middleware` to `['api', 'auth:sanctum']`.

## Tenant-based projects

When you choose **tenant** mode in the wizard, your app must provide the current tenant's ID. This is necessary because Laravel apps use different tenancy packages. Implement `Bytezoro\Notify\Contracts\TenantResolver`:

```php
namespace App\Notifications;

use Bytezoro\Notify\Contracts\TenantResolver;

class CurrentTenantResolver implements TenantResolver
{
    public function resolveTenantId(): int|string|null
    {
        return app('currentTenant')->getKey();
    }
}
```

Enter `App\Notifications\CurrentTenantResolver` in the wizard. Replace `currentTenant` with your tenancy package's current-tenant lookup. The resolver must work in web requests, API requests, and queued jobs. Provider settings are stored separately per tenant. If a tenant has no saved provider settings, the app's `.env` or config settings are used as a fallback.

## Configuration and troubleshooting

### Configure providers with environment variables

To use environment variables instead of the settings panel/API, set the provider and credentials in `config/notifications.php`. Example `.env` values:

```dotenv
NOTIFICATIONS_SMS_PROVIDER=twilio
TWILIO_ACCOUNT_SID=
TWILIO_AUTH_TOKEN=
TWILIO_FROM=

NOTIFICATIONS_PUSH_PROVIDER=onesignal
ONESIGNAL_APP_ID=
ONESIGNAL_API_KEY=
```

Saved database settings take precedence over config and environment settings.

### Common issues

- **Settings page/API returns 403:** Check the `manage-notification-settings` Gate and confirm the signed-in user has admin permission.
- **Credentials will not save:** Check that `APP_KEY` is set, migrations have run, and the request uses the correct credential keys for the selected provider.
- **SMS/push delivery fails:** Confirm the provider is enabled and configured, `routeNotificationForSms()` or `routeNotificationForPush()` returns a recipient, and the provider credentials are valid.
- **A tenant uses the wrong provider:** Check that the tenant resolver returns the correct tenant ID. Ensure queued jobs also have the current tenant context.

## Add a custom provider

You can use a custom gateway in addition to the built-in providers. Implement `Bytezoro\Notify\Contracts\ChannelTransport` and set its class in `config/notifications.php` at `notifications.channels.sms.transport` or `notifications.channels.push.transport`. Read custom transport credentials from your app's config.

---

To run the package tests:

```bash
composer install
composer test
```
