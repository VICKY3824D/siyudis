<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Email status untuk mahasiswa: pengajuan dikembalikan, draft BA dikirim, BA terbit (GLB-08).
 */
class NotifikasiMahasiswaMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $judul, public string $pesan) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->judul);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.notifikasi-mahasiswa');
    }
}
