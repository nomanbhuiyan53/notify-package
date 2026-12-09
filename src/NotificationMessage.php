<?php

namespace Bytezoro\Notify;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NotificationMessage extends Notification
{
    /**
     * @var array<int, string>
     */
    protected array $channels;

    /**
     * @var array<string, mixed>
     */
    protected array $data = [];

    protected ?string $messageBody = null;

    protected ?string $actionUrl = null;

    public function __construct(protected string $title)
    {
        $this->channels = config('notifications.default_channels', ['in-app']);
    }

    public static function make(string $title): static
    {
        return new static($title);
    }

    public function body(string $body): static
    {
        $this->messageBody = $body;

        return $this;
    }

    public function data(array $data): static
    {
        $this->data = array_merge($this->data, $data);

        return $this;
    }

    public function url(string $url): static
    {
        $this->actionUrl = $url;

        return $this;
    }

    public function channels(string|array ...$channels): static
    {
        $this->channels = array_values(array_unique(array_merge(...array_map(
            static fn (string|array $channel): array => is_array($channel) ? $channel : [$channel],
            $channels,
        ))));

        return $this;
    }

    public function via(mixed $notifiable): array
    {
        return $this->channels;
    }

    public function toMail(mixed $notifiable): MailMessage
    {
        $mail = (new MailMessage())
            ->subject($this->title)
            ->greeting($this->title);

        if ($this->messageBody !== null) {
            $mail->line($this->messageBody);
        }

        if ($this->actionUrl !== null) {
            $mail->action('View notification', $this->actionUrl);
        }

        return $mail;
    }

    /**
     * @return array{title: string, body: ?string, data: array<string, mixed>, url: ?string}
     */
    public function toArray(mixed $notifiable): array
    {
        return [
            'title' => $this->title,
            'body' => $this->messageBody,
            'data' => $this->data,
            'url' => $this->actionUrl,
        ];
    }

    public function toDatabase(mixed $notifiable): array
    {
        return $this->toArray($notifiable);
    }
}
