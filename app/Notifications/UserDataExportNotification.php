<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

class UserDataExportNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly string $filePath)
    {
    }

    public function via($notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail($notifiable): MailMessage
    {
        $url = URL::temporarySignedRoute(
            'api.user.export.download',
            now()->addHours(24),
            ['path' => base64_encode($this->filePath)]
        );

        return (new MailMessage)
            ->subject('Your Data Export is Ready')
            ->greeting('Hello ' . $notifiable->name . '!')
            ->line('As requested, we have prepared your data export.')
            ->line('This file contains your profile information, post history, social account connections, and your uploaded media.')
            ->action('Download Data Export', $url)
            ->line('This link will expire in 24 hours.')
            ->line('Thank you for using our platform!');
    }

    public function toArray($notifiable): array
    {
        return [
            'message' => 'Your data export is ready for download.',
            'type' => 'data_export',
            'file_path' => $this->filePath,
        ];
    }
}
