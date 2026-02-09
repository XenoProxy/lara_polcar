<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class PolcarPriceReportMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public int $updated,
        public int $total,
        public string $csvPath
    ) {}

    public function build(): self
    {
        return $this
            ->subject('Polcar Price Update Report')
            ->text('emails.polcar_report')
            ->attach($this->csvPath, [
                'as'   => basename($this->csvPath),
                'mime' => 'text/csv',
            ]);
    }
}
