<?php

namespace Bytezoro\Notify\Http\Controllers;

use Bytezoro\Notify\Services\ProviderSettings;
use Bytezoro\Notify\Models\NotificationProviderSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Illuminate\Validation\ValidationException;

class ProviderSettingsController
{
    public function __construct(protected ProviderSettings $settings)
    {
    }

    public function index(): View
    {
        return view('bytezoro-notify::settings', [
            'channels' => $this->channelData(),
        ]);
    }

    public function apiIndex(): JsonResponse
    {
        return response()->json(['data' => $this->channelData()]);
    }

    public function update(Request $request, string $channel): RedirectResponse
    {
        $this->save($request, $channel);

        return redirect()->route('bytezoro-notify.settings.index')
            ->with('status', ucfirst($channel).' provider settings saved.');
    }

    public function apiUpdate(Request $request, string $channel): JsonResponse
    {
        $setting = $this->save($request, $channel);

        return response()->json([
            'message' => ucfirst($channel).' provider settings saved.',
            'data' => [
                'channel' => $setting->channel,
                'provider' => $setting->provider,
                'enabled' => $setting->enabled,
                'credentials' => $this->credentialStatus($setting->credentials ?? []),
            ],
        ]);
    }

    public function apiDelete(string $channel): JsonResponse
    {
        $this->assertChannel($channel);
        $this->settings->remove($channel);

        return response()->json(['message' => ucfirst($channel).' provider settings removed.']);
    }

    protected function save(Request $request, string $channel): NotificationProviderSetting
    {
        $this->assertChannel($channel);
        $providers = array_keys(config("notifications.providers.{$channel}", []));
        $validated = $request->validate([
            'provider' => ['required', 'string', Rule::in($providers)],
            'credentials' => ['sometimes', 'array'],
            'enabled' => ['sometimes', 'boolean'],
        ]);

        $current = $this->settings->forChannel($channel, false);
        $credentials = $current?->provider === $validated['provider']
            ? ($current->credentials ?? [])
            : [];
        foreach ($validated['credentials'] ?? [] as $key => $value) {
            if ($value !== null && $value !== '') {
                $credentials[$key] = $value;
            }
        }

        $fields = config("notifications.provider_fields.{$channel}.{$validated['provider']}", []);
        foreach (array_keys($validated['credentials'] ?? []) as $key) {
            if (! array_key_exists($key, $fields)) {
                throw ValidationException::withMessages([
                    "credentials.{$key}" => 'This credential field is not supported for the selected provider.',
                ]);
            }
        }
        foreach ($validated['credentials'] ?? [] as $key => $value) {
            if (! is_string($value)) {
                throw ValidationException::withMessages([
                    "credentials.{$key}" => 'Credential values must be strings.',
                ]);
            }
        }

        foreach ($fields as $key => $field) {
            if (($field['required'] ?? false) && empty($credentials[$key])) {
                throw ValidationException::withMessages([
                    "credentials.{$key}" => "{$field['label']} is required.",
                ]);
            }
        }

        return $this->settings->save(
            $channel,
            $validated['provider'],
            $credentials,
            (bool) ($validated['enabled'] ?? true),
        );
    }

    protected function channelData(): array
    {
        $data = [];

        foreach (['sms', 'push'] as $channel) {
            $setting = $this->settings->forChannel($channel, false);
            $provider = $setting?->provider ?? config("notifications.provider_defaults.{$channel}");
            $credentials = $setting?->credentials
                ?? (is_string($provider) ? config("notifications.credentials.{$channel}.{$provider}", []) : []);
            $credentialStatus = $this->credentialStatus($credentials);
            $data[$channel] = [
                'providers' => config("notifications.provider_fields.{$channel}", []),
                'provider_labels' => config("notifications.provider_labels.{$channel}", []),
                'provider' => $provider,
                'enabled' => $setting?->enabled ?? ($provider !== null && $credentialStatus !== []),
                'configured' => $setting !== null || $credentialStatus !== [],
                'credentials' => $credentialStatus,
            ];
        }

        return $data;
    }

    protected function credentialStatus(array $credentials): array
    {
        $status = [];

        foreach ($credentials as $key => $value) {
            $status[$key] = is_string($value) && $value !== '' ? 'configured' : null;
        }

        return array_filter($status);
    }

    protected function assertChannel(string $channel): void
    {
        if (! in_array($channel, ['sms', 'push'], true)) {
            abort(404);
        }
    }
}
