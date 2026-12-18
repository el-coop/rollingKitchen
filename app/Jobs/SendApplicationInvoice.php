<?php

namespace App\Jobs;

use App\Models\Invoice;
use App\Models\Pdf;
use App\Notifications\InvoiceSent;
use App\Services\InvoiceService;
use Illuminate\Bus\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Notification;

class SendApplicationInvoice implements ShouldQueue {
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * @var Invoice
     */
    private $invoice;
    /**
     * @var string
     */
    private $recipient;
    /**
     * @var string
     */
    private $message;
    /**
     * @var array
     */
    private $bcc;
    /**
     * @var string
     */
    private $subject;
    /**
     * @var array
     */
    private $attachments;
    /**
     * @var false
     */
    private $split;

    /**
     * Create a new job instance.
     *
     * @param Invoice $invoice
     * @param string $recipient
     * @param string $subject
     * @param string $message
     * @param Collection $bcc
     */
    public function __construct(Invoice $invoice, string $recipient, string $subject, string $message, array $attachments, Collection $bcc, $split = false) {
        //
        $this->invoice = $invoice;
        $this->recipient = $recipient;
        $this->message = html_entity_decode($message);
        $this->bcc = $bcc;
        $this->subject = $subject;
        $this->attachments = $attachments;
        $this->split = $split;
    }

    /**
     * Execute the job.
     *
     * @param InvoiceService $service
     * @return void
     */
    public function handle() {
        $application = $this->invoice->owner;
        $language = $application->kitchen->user->language;

        $invoiceService = new InvoiceService($application, $this->split);
        $number = $this->invoice->formattedNumber;
        $extra = ['amount' => $this->invoice->extra_amount, 'name' => $this->invoice->extra_name];
        $invoiceService->generate($number, $this->invoice->items, $extra, $this->invoice->tax, null, $this->invoice->creditedInvoice?->formattedNumber)
            ->save("invoices/{$number}.pdf");

        $files = collect($this->attachments)->map(function($file) {
            $pdf = Pdf::find($file);
            return [
                'file' => storage_path("app/public/pdf/{$pdf->file}"),
                'name' => $pdf->name
            ];
        });

        $files->push([
            'file' => storage_path("app/invoices/{$number}.pdf"),
            'name' => "{$number}.pdf"
        ]);
        Notification::route('mail', $this->recipient)
            ->notify((new InvoiceSent($this->subject, $application->kitchen->user->name, $this->message, $language, $files->toArray(), $this->bcc->toArray()))->locale($language));

        Storage::delete("invoices/{$number}.pdf");
    }
}
