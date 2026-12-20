<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use App\Models\Post;

class PostFailed extends Notification implements ShouldQueue
{
    use Queueable;

    public $post;
    public $errorMessage;

    /**
     * Create a new notification instance.
     */
    public function __construct(Post $post, string $errorMessage)
    {
        $this->post = $post;
        $this->errorMessage = $errorMessage;
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
                    ->subject('Post Publication Failed')
                    ->error()
                    ->line("Your post '{$this->post->title}' failed to publish.")
                    ->line('Error: ' . $this->errorMessage)
                    ->action('View Post', route('posts.edit', $this->post->id))
                    ->line('Please check the details and try again.');
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'post_id' => $this->post->id,
            'title' => $this->post->title,
            'message' => 'Post failed: ' . $this->errorMessage,
            'type' => 'error'
        ];
    }
}
