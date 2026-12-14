<?php

namespace Bytezoro\Notify\Services;

use Bytezoro\Notify\Contracts\TenantResolver;
use Bytezoro\Notify\Models\NotificationProviderSetting;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use RuntimeException;

class ProviderSettings
{
    public function tenantId(): int|string|null
    {
        if (config('notifications.tenancy.mode', 'single') !== 'tenant') {
            return null;
        }

        $resolverClass = config('notifications.tenancy.resolver');

        if (! is_string($resolverClass) || $resolverClass === '') {
            throw new RuntimeException('Tenant mode requires a configured TenantResolver.');
        }

        $resolver = app($resolverClass);

        if (! $resolver instanceof TenantResolver) {
            throw new RuntimeException(sprintf(
                'The tenant resolver [%s] must implement [%s].',
                $resolverClass,
                TenantResolver::class,
            ));
        }

        $tenantId = $resolver->resolveTenantId();

        if ($tenantId === null || $tenantId === '') {
            throw new RuntimeException('Tenant mode is enabled, but no current tenant could be resolved.');
        }

        return $tenantId;
    }

    public function forChannel(string $channel, bool $fallbackToGlobal = true): ?NotificationProviderSetting
    {
        if (! Schema::hasTable('notification_provider_settings')) {
            return null;
        }

        $tenantId = $this->tenantId();
        $query = NotificationProviderSetting::query()
            ->where('channel', $channel);

        if ($tenantId !== null) {
            $setting = (clone $query)->where('scope', 'tenant:'.(string) $tenantId)->first();

            if ($setting !== null) {
                return $setting;
            }

            if (! $fallbackToGlobal) {
                return null;
            }
        }

        return $query->where('scope', 'global')->first();
    }

    /**
     * @return array{provider: string, transport: class-string, credentials: array<string, mixed>}|null
     */
    public function configurationForChannel(string $channel): ?array
    {
        $setting = $this->forChannel($channel);

        if ($setting !== null) {
            if (! $setting->enabled) {
                throw new RuntimeException("The configured [{$channel}] provider is disabled.");
            }

            $provider = $setting->provider;
            $transport = config("notifications.providers.{$channel}.{$provider}");

            if (! is_string($transport) || $transport === '') {
                throw new RuntimeException("The configured provider [{$provider}] has no transport for [{$channel}].");
            }

            return [
                'provider' => $provider,
                'transport' => $transport,
                'credentials' => $setting->credentials ?? [],
            ];
        }

        $customTransport = config("notifications.channels.{$channel}.transport");

        if (is_string($customTransport) && $customTransport !== '') {
            return [
                'provider' => 'custom',
                'transport' => $customTransport,
                'credentials' => [],
            ];
        }

        $provider = config("notifications.provider_defaults.{$channel}");

        if (! is_string($provider) || $provider === '') {
            return null;
        }

        $transport = config("notifications.providers.{$channel}.{$provider}");

        if (! is_string($transport) || $transport === '') {
            throw new RuntimeException("The configured provider [{$provider}] has no transport for [{$channel}].");
        }

        return [
            'provider' => $provider,
            'transport' => $transport,
            'credentials' => config("notifications.credentials.{$channel}.{$provider}", []),
        ];
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    public function save(string $channel, string $provider, array $credentials, bool $enabled = true): NotificationProviderSetting
    {
        $providers = config("notifications.providers.{$channel}", []);

        if (! array_key_exists($provider, $providers)) {
            throw new InvalidArgumentException("Unsupported {$channel} provider [{$provider}].");
        }

        $tenantId = $this->tenantId();
        $scope = $tenantId === null ? 'global' : 'tenant:'.(string) $tenantId;
        $query = NotificationProviderSetting::query()
            ->where('channel', $channel)
            ->where('scope', $scope);

        $setting = $query->first() ?? new NotificationProviderSetting();
        $setting->fill([
            'channel' => $channel,
            'provider' => $provider,
            'tenant_id' => $tenantId === null ? null : (string) $tenantId,
            'scope' => $scope,
            'credentials' => $credentials,
            'enabled' => $enabled,
        ]);
        $setting->save();

        return $setting;
    }

    public function remove(string $channel): void
    {
        if (! Schema::hasTable('notification_provider_settings')) {
            return;
        }

        $tenantId = $this->tenantId();
        $scope = $tenantId === null ? 'global' : 'tenant:'.(string) $tenantId;
        $query = NotificationProviderSetting::query()
            ->where('channel', $channel)
            ->where('scope', $scope);

        $query->delete();
    }
}
