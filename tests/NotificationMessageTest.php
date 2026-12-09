<?php

namespace Bytezoro\Notify\Tests;

use Bytezoro\Notify\Channels\PushChannel;
use Bytezoro\Notify\Channels\SmsChannel;
use Bytezoro\Notify\NotificationMessage;
use Bytezoro\Notify\NotificationServiceProvider;
use Bytezoro\Notify\Contracts\TenantResolver;
use Bytezoro\Notify\Services\ProviderSettings;
use Illuminate\Notifications\Channels\DatabaseChannel;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase;

class NotificationMessageTest extends TestCase
{
    protected function getEnvironmentSetUp($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        $app['config']->set('notifications.api.middleware', []);
        $app['config']->set('notifications.settings.api.middleware', []);
        $app['config']->set('notifications.settings.web.middleware', []);
    }

    protected function getPackageProviders($app): array
    {
        return [NotificationServiceProvider::class];
    }

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->timestamps();
        });

        Schema::create('notifications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::create('notification_provider_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('channel');
            $table->string('provider');
            $table->string('tenant_id')->nullable()->index();
            $table->string('scope')->default('global');
            $table->text('credentials');
            $table->boolean('enabled')->default(true);
            $table->timestamps();
            $table->unique(['channel', 'scope']);
        });
    }

    public function test_message_uses_only_the_selected_channel_and_exposes_in_app_payload(): void
    {
        $message = NotificationMessage::make('Order shipped')
            ->body('Your order is on its way.')
            ->data(['order_id' => 42])
            ->url('https://example.test/orders/42')
            ->channels('in-app');

        $this->assertSame(['in-app'], $message->via(new \stdClass()));
        $this->assertSame([
            'title' => 'Order shipped',
            'body' => 'Your order is on its way.',
            'data' => ['order_id' => 42],
            'url' => 'https://example.test/orders/42',
        ], $message->toDatabase(new \stdClass()));
    }

    public function test_sms_and_push_channels_are_registered_with_laravel(): void
    {
        $channels = $this->app->make(ChannelManager::class);

        $this->assertInstanceOf(SmsChannel::class, $channels->driver('sms'));
        $this->assertInstanceOf(PushChannel::class, $channels->driver('push'));
    }

    public function test_in_app_channel_uses_laravels_database_notification_channel(): void
    {
        $channels = $this->app->make(ChannelManager::class);

        $this->assertInstanceOf(DatabaseChannel::class, $channels->driver('in-app'));
        $this->assertSame(['in-app'], NotificationMessage::make('Hello')->via(new \stdClass()));
    }

    public function test_in_app_api_lists_and_marks_only_the_signed_in_users_notifications(): void
    {
        $user = TestUser::query()->create(['name' => 'A', 'email' => 'a@example.test']);
        $otherUser = TestUser::query()->create(['name' => 'B', 'email' => 'b@example.test']);

        $user->notify(NotificationMessage::make('Your order shipped')->channels('in-app'));
        $otherUser->notify(NotificationMessage::make('Private notification')->channels('in-app'));

        $notification = $user->notifications()->firstOrFail();
        $otherNotification = $otherUser->notifications()->firstOrFail();

        $this->actingAs($user)
            ->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonPath('data.0.data.title', 'Your order shipped');

        $this->actingAs($user)
            ->patchJson("/api/notifications/{$notification->id}/read")
            ->assertOk();

        $this->actingAs($user)
            ->patchJson("/api/notifications/{$otherNotification->id}/read")
            ->assertNotFound();

        $this->assertNotNull($notification->fresh()->read_at);
        $this->assertNull($otherNotification->fresh()->read_at);
    }

    public function test_provider_settings_api_encrypts_credentials_and_does_not_return_them(): void
    {
        $user = TestUser::query()->create(['name' => 'Admin', 'email' => 'admin@example.test']);
        $secret = 'twilio-test-secret';

        $this->actingAs($user)
            ->putJson('/api/notification-settings/sms', [
                'provider' => 'twilio',
                'credentials' => [
                    'account_sid' => 'AC123',
                    'auth_token' => $secret,
                    'from' => '+15551234567',
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.provider', 'twilio')
            ->assertJsonPath('data.credentials.auth_token', 'configured')
            ->assertDontSee($secret);

        $stored = DB::table('notification_provider_settings')->where('channel', 'sms')->first();

        $this->assertStringNotContainsString($secret, $stored->credentials);
        $this->assertSame($secret, (new \Bytezoro\Notify\Models\NotificationProviderSetting())
            ->newQuery()
            ->whereKey($stored->id)
            ->firstOrFail()
            ->credentials['auth_token']);
    }

    public function test_sms_notification_uses_the_selected_builtin_provider(): void
    {
        Http::fake();

        $user = TestUser::query()->create(['name' => 'A', 'email' => 'a@example.test']);
        app(ProviderSettings::class)->save('sms', 'twilio', [
            'account_sid' => 'AC123',
            'auth_token' => 'secret',
            'from' => '+15550000000',
        ]);

        $user->notify(NotificationMessage::make('Order shipped')->body('On the way')->channels('sms'));

        Http::assertSent(function ($request): bool {
            return str_contains($request->url(), '/Accounts/AC123/Messages.json')
                && $request['To'] === '+15551234567'
                && $request['From'] === '+15550000000'
                && $request['Body'] === 'On the way';
        });
    }

    public function test_push_notification_uses_the_selected_builtin_provider(): void
    {
        Http::fake();

        $user = TestUser::query()->create(['name' => 'A', 'email' => 'a@example.test']);
        app(ProviderSettings::class)->save('push', 'onesignal', [
            'app_id' => 'app-123',
            'api_key' => 'secret-key',
        ]);

        $user->notify(NotificationMessage::make('Order shipped')->body('On the way')->channels('push'));

        Http::assertSent(function ($request): bool {
            return $request->url() === 'https://api.onesignal.com/notifications'
                && $request->header('Authorization') === ['Key secret-key']
                && $request['app_id'] === 'app-123'
                && $request['include_subscription_ids'] === ['subscription-123'];
        });
    }

    public function test_tenant_mode_resolves_a_separate_provider_setting_per_tenant(): void
    {
        $appConfig = $this->app['config'];
        $appConfig->set('notifications.tenancy.mode', 'tenant');
        $appConfig->set('notifications.tenancy.resolver', TestTenantResolver::class);
        TestTenantResolver::$tenantId = 'tenant-a';

        $settings = app(ProviderSettings::class);
        $settings->save('sms', 'twilio', [
            'account_sid' => 'TENANT_A',
            'auth_token' => 'secret-a',
            'from' => '+15550000000',
        ]);

        TestTenantResolver::$tenantId = 'tenant-b';
        $this->assertNull($settings->forChannel('sms'));

        $settings->save('sms', 'vonage', [
            'api_key' => 'TENANT_B',
            'api_secret' => 'secret-b',
            'from' => 'Bytezoro',
        ]);

        TestTenantResolver::$tenantId = 'tenant-a';
        $this->assertSame('twilio', $settings->forChannel('sms')->provider);
        TestTenantResolver::$tenantId = 'tenant-b';
        $this->assertSame('vonage', $settings->forChannel('sms')->provider);
    }

    public function test_changing_provider_updates_the_channel_setting_instead_of_keeping_stale_settings(): void
    {
        $settings = app(ProviderSettings::class);
        $settings->save('sms', 'twilio', [
            'account_sid' => 'AC123',
            'auth_token' => 'secret',
            'from' => '+15550000000',
        ]);
        $settings->save('sms', 'vonage', [
            'api_key' => 'key',
            'api_secret' => 'secret',
            'from' => 'Bytezoro',
        ]);

        $this->assertSame(1, DB::table('notification_provider_settings')->where('channel', 'sms')->count());
        $this->assertSame('vonage', $settings->forChannel('sms')->provider);
    }

    public function test_install_command_writes_selected_tenant_and_provider_setup(): void
    {
        $path = config_path('bytezoro-notify.php');
        File::delete($path);

        try {
            $this->artisan('bytezoro-notify:install')
                ->expectsChoice(
                    'Choose application tenancy mode (single = global settings)',
                    'tenant',
                    ['single', 'tenant'],
                )
                ->expectsQuestion(
                    'Enter your TenantResolver class (it must implement '.TenantResolver::class.')',
                    TestTenantResolver::class,
                )
                ->expectsChoice(
                    'Choose an SMS provider (or none to configure later)',
                    'twilio',
                    ['none', 'twilio', 'vonage', 'ssl_wireless'],
                )
                ->expectsChoice(
                    'Choose a push provider (or none to configure later)',
                    'fcm',
                    ['none', 'fcm', 'onesignal', 'pusher_beams'],
                )
                ->expectsConfirmation('Run database migrations now?', 'no')
                ->assertExitCode(0);

            $setup = require $path;

            $this->assertSame('tenant', $setup['tenancy']['mode']);
            $this->assertSame(TestTenantResolver::class, $setup['tenancy']['resolver']);
            $this->assertSame('twilio', $setup['provider_defaults']['sms']);
            $this->assertSame('fcm', $setup['provider_defaults']['push']);
        } finally {
            File::delete($path);
        }
    }

    public function test_settings_web_panel_renders_provider_forms(): void
    {
        $user = TestUser::query()->create(['name' => 'Admin', 'email' => 'admin@example.test']);

        $this->actingAs($user)
            ->get('/notification-settings')
            ->assertOk()
            ->assertSee('Twilio')
            ->assertSee('Firebase FCM');
    }
}

class TestUser extends Authenticatable
{
    use Notifiable;

    protected $table = 'users';

    protected $guarded = [];

    public function routeNotificationForSms(): string
    {
        return '+15551234567';
    }

    public function routeNotificationForPush(): string
    {
        return 'subscription-123';
    }
}

class TestTenantResolver implements TenantResolver
{
    public static int|string|null $tenantId = null;

    public function resolveTenantId(): int|string|null
    {
        return self::$tenantId;
    }
}
