<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Collection;

class AppointmentUpdate extends Mailable
{
    /** @param 'booked'|'changed'|'cancelled'|'ready'|'reminder' $event */
    public function __construct(public Collection $appointments, public string $event) {}

    public function envelope(): Envelope
    {
        $count = $this->appointments->count();

        return new Envelope(subject: match (true) {
            $this->event === 'ready' => 'Your car is ready to collect from Karigor',
            $this->event === 'reminder' => 'Reminder: your car is due at Karigor tomorrow',
            $count === 1 => "Your Karigor appointment is {$this->event}",
            default => 'Your '.$count." Karigor appointments are {$this->event}",
        });
    }

    public function content(): Content
    {
        return new Content(text: 'mail.appointment');
    }
}
