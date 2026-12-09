<?php

namespace Bytezoro\Notify\Console;

use Bytezoro\Notify\Contracts\TenantResolver;
use Bytezoro\Notify\Tenancy\NullTenantResolver;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;

class InstallNotificationsCommand extends Command
{
    protected $signature = 'bytezoro-notify:install';

    protected $description = 'Configure Bytezoro Notify and choose notification providers';

    public function handle(): int
    {
        $mode = $this->choice('Choose application tenancy mode (single = global settings)', [
            'single',
            'tenant',
        ], 'single');

        $resolver = NullTenantResolver::class;

        if ($mode === 'tenant') {
            $resolver = trim((string) $this->ask(
                'Enter your TenantResolver class (it must implement '.TenantResolver::class.')',
            ));

            if (! class_exists($resolver) || ! is_subclass_of($resolver, TenantResolver::class)) {
                $this->error('The tenant resolver class must exist and implement '.TenantResolver::class.'.');

                return self::FAILURE;
            }
        }

        $smsProvider = $this->choice('Choose an SMS provider (or none to configure later)', [
            'none',
            'twilio',
            'vonage',
            'ssl_wireless',
        ], 'none');

        $pushProvider = $this->choice('Choose a push provider (or none to configure later)', [
            'none',
            'fcm',
            'onesignal',
            'pusher_beams',
        ], 'none');

        $setup = [
            'tenancy' => [
                'mode' => $mode,
                'resolver' => $resolver,
            ],
            'provider_defaults' => array_filter([
                'sms' => $smsProvider === 'none' ? null : $smsProvider,
                'push' => $pushProvider === 'none' ? null : $pushProvider,
            ]),
        ];

        $path = config_path('bytezoro-notify.php');

        if (File::exists($path) && ! $this->confirm('Overwrite the existing Bytezoro Notify setup?', false)) {
            $this->error('Setup was not changed.');

            return self::FAILURE;
        }

        if (File::put($path, "<?php\n\nreturn ".var_export($setup, true).";\n") === false) {
            $this->error('Could not write config/bytezoro-notify.php.');

            return self::FAILURE;
        }

        if ($this->confirm('Run database migrations now?', true)) {
            if (Artisan::call('migrate', [], $this->output) !== self::SUCCESS) {
                $this->error('The migrations failed. Fix the migration error and run php artisan migrate.');

                return self::FAILURE;
            }
        }

        $this->info('Bytezoro Notify setup saved to config/bytezoro-notify.php.');
        $this->info('Configure provider credentials in the protected notification settings panel or API.');

        return self::SUCCESS;
    }
}
