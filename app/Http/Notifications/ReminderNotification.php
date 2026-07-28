<?php

namespace App\Notifications;

use App\Models\Reminder;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class ReminderNotification extends Notification
{
    use Queueable;

    /** @var Reminder The reminder instance */
    protected $reminder;

    /**
     * Create a new notification instance
     * 
     * @param Reminder $reminder
     */
    public function __construct(Reminder $reminder)
    {
        $this->reminder = $reminder;
    }

    /**
     * Get the notification's delivery channels
     * 
     * @param mixed $notifiable
     * @return array
     */
    public function via($notifiable)
    {
        return ['database'];
    }

    /**
     * Get the database representation of the notification
     * 
     * @param mixed $notifiable
     * @return array
     */
    public function toDatabase($notifiable)
    {
        return [
            'title' => '🔔 تذكير بحدث',
            'message' => "حان وقت الحدث: {$this->reminder->event->title}",
            'event_id' => $this->reminder->calendar_event_id,
            'event_title' => $this->reminder->event->title,
            'reminder_time' => $this->reminder->reminder_time->toDateTimeString()
        ];
    }
}