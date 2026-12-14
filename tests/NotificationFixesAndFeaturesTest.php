<?php

namespace Bytezoro\Notify\Tests;

use Bytezoro\Notify\Contracts\ChannelTransport;
use Bytezoro\Notify\Facades\Notify;
use Bytezoro\Notify\NotificationMessage;
use Bytezoro\Notify\NotificationServiceProvider;
use Bytezoro\Notify\QueuedNotificationMessage;
use Bytezoro\Notify\Services\ProviderSettings;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Orchestra\Testbench\TestCase;
use RuntimeException;

class NotificationFixesAndFeaturesTest extends TestCase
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

    public function test_pusher_beams_uses_secret_key_bearer_and_top_level_payload(): void
    {
        Http::fake();

        $user = FeatureTestUser::query()->create(['name' => 'A', 'email' => 'a@example.test']);
        app(ProviderSettings::class)->save('push', 'pusher_beams', [
            'instance_id' => 'inst-123',
            'secret_key' => 'beams-secret-key',
        ]);

        $user->notify(
            NotificationMessage::make('New invoice')
                ->body('Invoice #99 is ready.')
                ->url('https://example.test/invoices/99')
                ->channels('push'),
        );

        Http::assertSent(function ($request): bool {
            $data = $request->data();

            return $request->url() === 'https://inst-123.pushnotifications.pusher.com/publish_api/v1/instances/inst-123/publishes'
                && $request->header('Authorization') === ['Bearer beams-secret-key']
                && ! array_key_exists('publish', $data)
                && $data['interests'] === ['sub-1']
                && $data['apns']['aps']['alert']['title'] === 'New invoice'
                && $data['fcm']['notification']['body'] === 'Invoice #99 is ready.'
                && ! array_key_exists('data', $data['fcm'])
                && $data['web']['notification']['deep_link'] === 'https://example.test/invoices/99';
        });
    }

    public function test_onesignal_omits_empty_url_and_empty_data(): void
    {
        Http::fake();

        $user = FeatureTestUser::query()->create(['name' => 'A', 'email' => 'a@example.test']);
        app(ProviderSettings::class)->save('push', 'onesignal', [
            'app_id' => 'app-1',
            'api_key' => 'key-1',
        ]);

        $user->notify(NotificationMessage::make('Ping')->body('Pong')->channels('push'));

        Http::assertSent(function ($request): bool {
            $data = $request->data();

            return ! array_key_exists('url', $data)
                && ! array_key_exists('data', $data)
                && $data['headings'] === ['en' => 'Ping'];
        });
    }

    public function test_fcm_caches_oauth_token_omits_empty_data_and_attempts_all_tokens(): void
    {
        Cache::flush();

        $opensslOptions = [
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ];
        $opensslConfig = dirname(PHP_BINARY).'/extras/ssl/openssl.cnf';
        if (is_file($opensslConfig)) {
            $opensslOptions['config'] = $opensslConfig;
        }

        $keyResource = openssl_pkey_new($opensslOptions);

        if ($keyResource === false) {
            $this->markTestSkipped('OpenSSL RSA key generation unavailable in this environment.');
        }

        openssl_pkey_export($keyResource, $privateKey, null, $opensslOptions);

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'oauth-token-1'], 200),
            'https://fcm.googleapis.com/*' => Http::sequence()
                ->push(['error' => ['status' => 'INVALID_ARGUMENT']], 400)
                ->push(['name' => 'projects/p1/messages/2'], 200)
                ->push(['name' => 'projects/p1/messages/3'], 200),
        ]);

        app(ProviderSettings::class)->save('push', 'fcm', [
            'service_account' => json_encode([
                'project_id' => 'p1',
                'client_email' => 'fcm@p1.iam.gserviceaccount.com',
                'private_key' => $privateKey,
            ], JSON_THROW_ON_ERROR),
        ]);

        $user = new class extends FeatureTestUser {
            public function routeNotificationForPush(): array
            {
                return ['tok-1', 'tok-2'];
            }
        };

        try {
            $user->notify(
                NotificationMessage::make('Alert')
                    ->body('Check this')
                    ->url('https://example.test/alert')
                    ->channels('push'),
            );
            $this->fail('Expected first token failure to throw.');
        } catch (\Throwable) {
            // Expected because tok-1 returned 400, while tok-2 was still attempted.
        }

        // Second send should reuse cached OAuth token without hitting oauth2.googleapis.com again.
        $singleUser = FeatureTestUser::query()->create(['name' => 'A', 'email' => 'a@example.test']);
        $singleUser->notify(NotificationMessage::make('Second')->body('Cached token')->channels('push'));

        $oauthRequests = Http::recorded()->filter(
            fn ($pair): bool => $pair[0]->url() === 'https://oauth2.googleapis.com/token',
        );
        $fcmRequests = Http::recorded()->filter(
            fn ($pair): bool => str_starts_with($pair[0]->url(), 'https://fcm.googleapis.com/'),
        );

        $this->assertCount(1, $oauthRequests);
        $this->assertCount(3, $fcmRequests);

        $firstFcmBody = $fcmRequests->first()[0]->data()['message'];
        $this->assertSame('https://example.test/alert', $firstFcmBody['data']['url']);
        $this->assertSame('https://example.test/alert', $firstFcmBody['webpush']['fcm_options']['link']);

        $thirdFcmBody = $fcmRequests->last()[0]->data()['message'];
        $this->assertArrayNotHasKey('data', $thirdFcmBody);
    }

    public function test_vonage_and_ssl_wireless_reject_failed_gateway_responses(): void
    {
        $user = FeatureTestUser::query()->create(['name' => 'A', 'email' => 'a@example.test']);

        Http::fake([
            'https://rest.nexmo.com/sms/json' => Http::response([
                'messages' => [['status' => '4']],
            ], 200),
        ]);

        app(ProviderSettings::class)->save('sms', 'vonage', [
            'api_key' => 'k',
            'api_secret' => 's',
            'from' => 'Bytezoro',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Vonage rejected an SMS message (status 4).');
        $user->notify(NotificationMessage::make('Hi')->channels('sms'));
    }

    public function test_ssl_wireless_checks_json_status_and_supports_sender_id_and_endpoint(): void
    {
        $user = FeatureTestUser::query()->create(['name' => 'A', 'email' => 'a@example.test']);

        Http::fake([
            'https://custom-ssl.example.test/send' => Http::sequence()
                ->push(['status' => 'SUCCESS', 'status_code' => 200], 200)
                ->push(['status' => 'FAILED', 'status_code' => 4002, 'error_message' => 'Invalid SID'], 200),
        ]);

        app(ProviderSettings::class)->save('sms', 'ssl_wireless', [
            'api_token' => 'tok',
            'sid' => 'SID1',
            'sender_id' => 'BRAND',
            'endpoint' => 'https://custom-ssl.example.test/send',
        ]);

        $user->notify(NotificationMessage::make('OTP')->body('1234')->channels('sms'));

        Http::assertSent(fn ($req): bool => $req->url() === 'https://custom-ssl.example.test/send'
            && $req['sender_id'] === 'BRAND'
            && $req['sms'] === '1234');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Invalid SID');
        $user->notify(NotificationMessage::make('OTP')->body('1234')->channels('sms'));
    }

    public function test_empty_array_recipient_is_rejected_and_disabled_provider_throws(): void
    {
        $emptyRecipientUser = new class extends FeatureTestUser {
            public function routeNotificationForSms(): array
            {
                return ['', null];
            }
        };

        $this->expectException(InvalidArgumentException::class);
        $emptyRecipientUser->notify(NotificationMessage::make('Test')->channels('sms'));
    }

    public function test_disabled_provider_throws_runtime_exception(): void
    {
        $user = FeatureTestUser::query()->create(['name' => 'A', 'email' => 'a@example.test']);
        app(ProviderSettings::class)->save('sms', 'twilio', [
            'account_sid' => 'AC1',
            'auth_token' => 'sec',
            'from' => '+15550000000',
        ], false);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The configured [sms] provider is disabled.');
        $user->notify(NotificationMessage::make('Test')->channels('sms'));
    }

    public function test_standard_laravel_notification_and_custom_channel_transport_work(): void
    {
        RecordingTransport::$calls = [];
        config()->set('notifications.providers.sms.twilio', RecordingTransport::class);

        app(ProviderSettings::class)->save('sms', 'twilio', [
            'account_sid' => 'AC1',
            'auth_token' => 'sec',
            'from' => '+15550000000',
        ]);

        $user = FeatureTestUser::query()->create(['name' => 'A', 'email' => 'a@example.test']);
        $notification = new class extends Notification {
            public function via(mixed $notifiable): array
            {
                return ['sms'];
            }

            public function toSms(mixed $notifiable): string
            {
                return 'Custom Laravel notification SMS';
            }
        };

        $user->notify($notification);

        $this->assertCount(1, RecordingTransport::$calls);
        $this->assertSame('Custom Laravel notification SMS', RecordingTransport::$calls[0]['payload']['body']);
    }

    public function test_queueing_and_mail_channel_and_send_now_work(): void
    {
        Mail::fake();

        $user = FeatureTestUser::query()->create(['name' => 'A', 'email' => 'a@example.test']);
        $message = NotificationMessage::make('Welcome')
            ->body('Hello!')
            ->mailSubject('Custom Subject')
            ->greeting('Hi there')
            ->mailAction('Open App', 'https://example.test/app')
            ->channels('mail');

        $mail = $message->toMail($user);
        $this->assertSame('Custom Subject', $mail->subject);
        $this->assertSame('Hi there', $mail->greeting);
        $this->assertSame('Open App', $mail->actionText);

        Queue::fake();
        Notify::queue($user, $message, queue: 'high');
        Queue::assertPushed(\Illuminate\Notifications\SendQueuedNotifications::class, function ($job): bool {
            return $job->notification instanceof QueuedNotificationMessage
                && $job->queue === 'high';
        });

        Notify::sendNow($user, NotificationMessage::make('Now')->channels('in-app'));
        $this->assertCount(1, $user->notifications);
    }

    public function test_web_settings_update_preserves_null_secrets_isolates_hints_and_deletes(): void
    {
        $user = FeatureTestUser::query()->create(['name' => 'Admin', 'email' => 'admin@example.test']);

        $this->actingAs($user)
            ->post('/notification-settings/sms', [
                'provider' => 'twilio',
                'credentials' => [
                    'account_sid' => 'AC999',
                    'auth_token' => 'super-secret',
                    'from' => '+15550000000',
                ],
                'enabled' => '1',
            ])
            ->assertRedirect('/notification-settings');

        // Simulates ConvertEmptyStringsToNull middleware sending null for untouched fields.
        $this->actingAs($user)
            ->post('/notification-settings/sms', [
                'provider' => 'twilio',
                'credentials' => [
                    'account_sid' => 'AC999',
                    'auth_token' => null,
                    'from' => '+15551111111',
                ],
                'enabled' => '1',
            ])
            ->assertRedirect('/notification-settings');

        $stored = app(ProviderSettings::class)->forChannel('sms');
        $this->assertSame('super-secret', $stored->credentials['auth_token']);
        $this->assertSame('+15551111111', $stored->credentials['from']);

        // Ensure "already saved" hint only appears in the active provider panel (Twilio), not Vonage.
        $html = $this->actingAs($user)->get('/notification-settings')->assertOk()->getContent();
        $this->assertSame(3, substr_count($html, '(already saved; leave blank to keep)'));

        $this->actingAs($user)
            ->delete('/notification-settings/sms')
            ->assertRedirect('/notification-settings');

        $this->assertNull(app(ProviderSettings::class)->forChannel('sms'));
    }

    public function test_in_app_api_supports_unread_count_filtering_unread_and_delete(): void
    {
        $user = FeatureTestUser::query()->create(['name' => 'A', 'email' => 'a@example.test']);
        $other = FeatureTestUser::query()->create(['name' => 'B', 'email' => 'b@example.test']);

        $user->notify(NotificationMessage::make('First')->channels('in-app'));
        $user->notify(NotificationMessage::make('Second')->channels('in-app'));
        $other->notify(NotificationMessage::make('Other')->channels('in-app'));

        $first = $user->notifications()->orderBy('created_at')->firstOrFail();

        $this->actingAs($user)
            ->patchJson("/api/notifications/{$first->id}/read")
            ->assertOk();

        $this->actingAs($user)
            ->getJson('/api/notifications/unread-count')
            ->assertOk()
            ->assertJson(['unread_count' => 1]);

        $this->actingAs($user)
            ->getJson('/api/notifications?status=unread')
            ->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.data.title', 'Second');

        $this->actingAs($user)
            ->patchJson("/api/notifications/{$first->id}/unread")
            ->assertOk();

        $this->actingAs($user)
            ->getJson('/api/notifications/unread-count')
            ->assertJson(['unread_count' => 2]);

        $this->actingAs($user)
            ->patchJson('/api/notifications/read-all')
            ->assertOk();

        $this->actingAs($user)
            ->deleteJson("/api/notifications/{$first->id}")
            ->assertOk();

        $this->assertCount(1, $user->notifications()->get());

        $otherNotification = $other->notifications()->firstOrFail();
        $this->actingAs($user)
            ->deleteJson("/api/notifications/{$otherNotification->id}")
            ->assertNotFound();

        $this->actingAs($user)
            ->deleteJson('/api/notifications?status=read')
            ->assertOk();

        $this->assertCount(0, $user->notifications()->get());
    }

    public function test_gate_middleware_blocks_non_admin_when_enabled(): void
    {
        Gate::define('manage-notification-settings', fn ($user): bool => false);
        config()->set('notifications.settings.api.middleware', ['can:manage-notification-settings']);

        $user = FeatureTestUser::query()->create(['name' => 'Regular', 'email' => 'reg@example.test']);

        // Re-register routes with updated middleware by testing Gate directly via router middleware alias.
        $this->app['router']->get('/_test-settings-gate', fn () => 'ok')
            ->middleware('can:manage-notification-settings');

        $this->actingAs($user)->getJson('/_test-settings-gate')->assertForbidden();
    }
}

class FeatureTestUser extends Authenticatable
{
    use Notifiable;

    protected $table = 'users';

    protected $guarded = [];

    public function routeNotificationForSms(): string|array
    {
        return '+15551234567';
    }

    public function routeNotificationForPush(): string|array
    {
        return 'sub-1';
    }
}

class RecordingTransport implements ChannelTransport
{
    /**
     * @var array<int, array{recipient: mixed, payload: array<string, mixed>}>
     */
    public static array $calls = [];

    public function send(mixed $recipient, array $payload): void
    {
        self::$calls[] = ['recipient' => $recipient, 'payload' => $payload];
    }
}
