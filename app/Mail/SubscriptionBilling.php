<?php

namespace App\Mail;

use App\Mail\Concerns\AttachesInvoicePdf;
use App\Support\Facades\AccountManager;
use App\Support\Facades\Settings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class SubscriptionBilling extends Mailable implements ShouldQueue
{
    use AttachesInvoicePdf, Queueable, SerializesModels;

    /** Attempts before the queue gives up and calls failed(). */
    public int $tries = 3;

    /** Seconds to wait between attempts. */
    public array $backoff = [60, 300];

    public $admins = [];

    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct(public $invoice)
    {
        $admins = AccountManager::users($invoice->owner())->orgAdmins();

        if ($admins) {
            foreach ($admins as $admin) {
                $this->admins[] = $admin->attribute('first_name').' '.$admin->attribute('last_name');
            }
        }
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        return $this->replyTo(Settings::get('invoice_reply_to_email'), Settings::get('invoice_reply_to_name'))
            ->subject('Invoice')
            ->markdown('emails.support.bill');
    }
}
