<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Audio grabado por el celular al activar el SOS, adjunto para los contactos que recibieron la alerta. */
class SosAudio extends Mailable
{
    public function __construct(
        public string $contactName,
        public string $ownerName,
        public string $sentAt,
        public int $durationSeconds,
        public string $audioBytes,
        public string $mime,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "🎙️ Audio de la alerta SOS de {$this->ownerName} - ALERT SYNC");
    }

    public function content(): Content
    {
        return new Content(view: 'emails.sos-audio');
    }

    public function attachments(): array
    {
        $extension = str_contains($this->mime, 'mp4') || str_contains($this->mime, 'm4a') ? 'm4a' : 'audio';

        return [
            Attachment::fromData(fn () => $this->audioBytes, "audio-sos.{$extension}")->withMime($this->mime),
        ];
    }
}
