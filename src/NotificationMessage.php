<?php

namespace Bytezoro\Notify;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NotificationMessage extends Notification
{
    use Queueable;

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

    protected ?string $smsText = null;

    /**
     * @var array<string, mixed>
     */
    protected array $pushOverrides = [];

    protected ?string $emailSubject = null;

    protected ?string $emailGreeting = null;

    protected string $emailActionText = 'View notification';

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

    public function smsBody(string $body): static
    {
        $this->smsText = $body;

        return $this;
    }

    /**
     * @param  array<string, mixed>  $options
     */
    public function push(array $options): static
    {
        $this->pushOverrides = array_merge($this->pushOverrides, $options);

        return $this;
    }

    public function mailSubject(string $subject): static
    {
        $this->emailSubject = $subject;

        return $this;
    }

    public function greeting(string $greeting): static
    {
        $this->emailGreeting = $greeting;

        return $this;
    }

    public function mailAction(string $text, ?string $url = null): static
    {
        $this->emailActionText = $text;

        if ($url !== null) {
            $this->actionUrl = $url;
        }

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

    public function queued(?string $connection = null, ?string $queue = null): QueuedNotificationMessage
    {
        $queued = new QueuedNotificationMessage($this->title);
        $queued->channels = $this->channels;
        $queued->data = $this->data;
        $queued->messageBody = $this->messageBody;
        $queued->actionUrl = $this->actionUrl;
        $queued->smsText = $this->smsText;
        $queued->pushOverrides = $this->pushOverrides;
        $queued->emailSubject = $this->emailSubject;
        $queued->emailGreeting = $this->emailGreeting;
        $queued->emailActionText = $this->emailActionText;
        $queued->connection = $connection ?? $this->connection ?? config('notifications.queue.connection');
        $queued->queue = $queue ?? $this->queue ?? config('notifications.queue.name');
        $queued->delay = $this->delay;

        return $queued;
    }

    public function via(mixed $notifiable): array
    {
        return $this->channels;
    }

    public function toMail(mixed $notifiable): MailMessage
    {
        $mail = (new MailMessage())
            ->subject($this->emailSubject ?? $this->title)
            ->greeting($this->emailGreeting ?? $this->title);

        if ($this->messageBody !== null) {
            $mail->line($this->messageBody);
        }

        if ($this->actionUrl !== null) {
            $mail->action($this->emailActionText, $this->actionUrl);
        }

        return $mail;
    }

    /**
     * @return array{body: string, data: array<string, mixed>}
     */
    public function toSms(mixed $notifiable): array
    {
        return [
            'body' => $this->smsText ?? $this->messageBody ?? $this->title,
            'data' => $this->data,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toPush(mixed $notifiable): array
    {
        return array_merge($this->toArray($notifiable), $this->pushOverrides);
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
