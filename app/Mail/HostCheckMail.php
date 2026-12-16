<?php

namespace App\Mail;

use App\Models\HostVerification;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/** The answer to a host's ID check. */
class HostCheckMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public HostVerification $verification) {}

    public function build(): self
    {
        $approved = $this->verification->status === 'approved';

        return $this->subject($approved ? 'Your ID check: approved' : 'Your ID check: not approved')
            ->view('emails.host-check', [
                'name' => $this->verification->user->name,
                'approved' => $approved,
                'reason' => $this->verification->reason,
                'url' => route('host.payments', ['tab' => 'accounts']),
            ]);
    }
}
