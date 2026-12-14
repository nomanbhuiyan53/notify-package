<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Notification provider settings</title>
    <style>
        body { font: 16px system-ui, sans-serif; margin: 2rem auto; max-width: 760px; padding: 0 1rem; }
        fieldset { border: 1px solid #ccc; border-radius: 8px; margin: 1.5rem 0; padding: 1rem; }
        label { display: block; margin: 1rem 0 .35rem; }
        input, select, textarea { box-sizing: border-box; padding: .6rem; width: 100%; }
        button { cursor: pointer; margin-top: 1rem; padding: .6rem 1rem; }
        .status { background: #e7f8e7; padding: .75rem; }
        .note { color: #555; font-size: .9rem; margin: .5rem 0; }
        .actions { display: flex; gap: .75rem; align-items: center; }
        .danger { background: #fff0f0; border: 1px solid #d99; color: #900; }
    </style>
</head>
<body>
    <h1>Notification provider settings</h1>
    @if (session('status'))
        <p class="status">{{ session('status') }}</p>
    @endif
    @if (isset($errors) && $errors->any())
        <div role="alert">
            <p>Settings could not be saved:</p>
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif
    @foreach ($channels as $channel => $settings)
        <fieldset>
            <legend>{{ ucfirst($channel) }}</legend>
            @if (!empty($settings['inherited']))
                <p class="note">Currently inheriting global settings ({{ $settings['provider_labels'][$settings['provider']] ?? $settings['provider'] }}). Save below to override for this tenant.</p>
            @endif
            <form method="post" action="{{ route('bytezoro-notify.settings.update', $channel) }}">
                @csrf
                <label for="{{ $channel }}-provider">Provider</label>
                <select id="{{ $channel }}-provider" name="provider" required>
                    @foreach ($settings['providers'] as $provider => $fields)
                        <option value="{{ $provider }}" @selected($settings['provider'] === $provider)>
                            {{ $settings['provider_labels'][$provider] ?? str($provider)->replace('_', ' ')->title() }}
                        </option>
                    @endforeach
                </select>
                @foreach ($settings['providers'] as $provider => $fields)
                    <div data-provider="{{ $provider }}" @if ($settings['provider'] !== $provider) hidden @endif>
                        @foreach ($fields as $key => $field)
                            <label for="{{ $channel }}-{{ $provider }}-{{ $key }}">
                                {{ $field['label'] }}
                                @if ($settings['provider'] === $provider && !empty($settings['credentials'][$key]))
                                    (already saved; leave blank to keep)
                                @endif
                            </label>
                            @if ($field['textarea'] ?? false)
                                <textarea id="{{ $channel }}-{{ $provider }}-{{ $key }}"
                                    name="credentials[{{ $key }}]" rows="6"></textarea>
                            @else
                                <input id="{{ $channel }}-{{ $provider }}-{{ $key }}"
                                    name="credentials[{{ $key }}]"
                                    type="{{ ($field['secret'] ?? false) ? 'password' : 'text' }}"
                                    autocomplete="off">
                            @endif
                        @endforeach
                    </div>
                @endforeach
                <input type="hidden" name="enabled" value="0">
                <label>
                    <input type="checkbox" name="enabled" value="1" style="width:auto" @checked($settings['enabled'])>
                    Enable provider
                </label>
                <div class="actions">
                    <button type="submit">Save {{ $channel }} settings</button>
                </div>
            </form>
            @if (!empty($settings['has_saved_setting']))
                <form method="post" action="{{ route('bytezoro-notify.settings.destroy', $channel) }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="danger">Remove {{ $channel }} settings</button>
                </form>
            @endif
        </fieldset>
    @endforeach
    <script>
        document.querySelectorAll('fieldset').forEach((fieldset) => {
            const select = fieldset.querySelector('select');
            const syncProviderFields = () => {
                fieldset.querySelectorAll('[data-provider]').forEach((panel) => {
                    const selected = panel.dataset.provider === select.value;
                    panel.hidden = !selected;
                    panel.querySelectorAll('input, textarea').forEach((field) => {
                        field.disabled = !selected;
                    });
                });
            };
            select.addEventListener('change', syncProviderFields);
            syncProviderFields();
        });
    </script>
</body>
</html>
