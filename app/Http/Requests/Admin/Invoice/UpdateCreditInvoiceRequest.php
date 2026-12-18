<?php

namespace App\Http\Requests\Admin\Invoice;

use App\Jobs\SendApplicationInvoice;
use App\Jobs\SendDebtorInvoice;
use App\Models\Application;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Services\InvoiceService;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCreditInvoiceRequest extends FormRequest {

    private $invoice;
    private $isApplication;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool {
        $this->invoice = $this->route('invoice');
        $this->isApplication = $this->invoice->owner instanceof Application;
        return $this->invoice->credited_invoice_id && $this->user()->can('update', $this->invoice);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array {
        $rules = collect([
            'items' => 'required|array|min:1',
            'items.*.item' => 'required|string',
            'items.*.quantity' => 'required|integer|not_in:0',
            'items.*.unitPrice' => 'required|numeric|min:0',
            'extra_amount' => 'nullable|numeric'
        ]);
        if (!$this->isApplication) {
            $rules = $rules->merge([
                'items.*.tax' => 'required|in:0,6,9,21'
            ]);
        }
        if (!$this->input('file_download', false) && $this->willBeSent()) {
            $rules = $rules->merge([
                'recipient' => 'required|email',
                'bcc' => 'nullable|email',
                'message' => 'required|string',
                'subject' => 'required|string',
            ]);
        }
        return $rules->toArray();
    }

    public function withValidator($validator) {
        $owner = $this->isApplication ? $this->invoice->owner->kitchen : $this->invoice->owner;

        $validator->after(function ($validator) use ($owner) {
            if (!isset($owner->data[5]) || !isset($owner->data[2]) || !isset($owner->data[3]) || !isset($owner->data[4])) {
                $validator->errors()->add('help', __('admin/invoices.billingDetailsMissing'));
            }
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $credit = -1 * (Invoice::totalWithTax($this->lines()) + $this->input('extra_amount', 0));
            if ($credit <= 0) {
                $validator->errors()->add('help', __('admin/invoices.creditNotNegative'));
            } else if (round($credit, 2) > $this->invoice->creditedInvoice->leftToCredit($this->invoice)) {
                $validator->errors()->add('help', __('admin/invoices.creditTooHigh'));
            }
        });
    }

    private function willBeSent() {
        return $this->has('send') || $this->invoice->number != 0;
    }

    private function lines() {
        return collect($this->input('items'))->map(function ($item) {
            if ($this->isApplication) {
                $item['tax'] = $this->invoice->tax;
            }
            return $item;
        });
    }

    public function commit() {
        $lines = $this->lines();
        $owner = $this->invoice->owner;

        if ($this->input('file_download', false)) {
            $number = $this->invoice->formattedNumber;
            $invoiceService = new InvoiceService($owner);
            $invoice = $invoiceService->generate($number, $lines, [
                'name' => $this->extra_name,
                'amount' => $this->extra_amount
            ], $this->isApplication ? $this->invoice->tax : null, $this->invoice->created_at, $this->invoice->creditedInvoice->formattedNumber);
            return $invoice->download($number);
        }

        if ($this->has('send') && $this->invoice->number == 0) {
            $this->invoice->assignNumber();
        }
        $this->invoice->items()->delete();
        foreach ($lines as $line) {
            $invoiceItem = new InvoiceItem;
            $invoiceItem->quantity = $line['quantity'];
            $invoiceItem->name = $line['item'];
            $invoiceItem->unit_price = $line['unitPrice'];
            $invoiceItem->tax = $this->isApplication ? 0 : $line['tax'];
            $this->invoice->items()->save($invoiceItem);
        }

        $this->invoice->amount = $this->isApplication ? Invoice::subtotal($lines) : Invoice::totalWithTax($lines);
        $this->invoice->extra_amount = $this->input('extra_amount') ?: 0;
        $this->invoice->extra_name = $this->extra_name;
        $this->invoice->note = $this->note;
        $this->invoice->save();

        if ($this->willBeSent()) {
            $this->send();
        }
        return $this->invoice->load('payments');
    }

    private function send() {
        $bcc = collect([
            $this->input('bcc', false),
            $this->filled('accountant') ? app('settings')->get('accountant_email') : false
        ])->filter();

        if ($this->isApplication) {
            SendApplicationInvoice::dispatch($this->invoice, $this->input('recipient'), $this->input('subject'), $this->input('message'), $this->input('attachments', []), $bcc);
        } else {
            SendDebtorInvoice::dispatch($this->invoice, $this->input('recipient'), $this->input('subject'), $this->input('message'), $bcc);
        }
    }
}
