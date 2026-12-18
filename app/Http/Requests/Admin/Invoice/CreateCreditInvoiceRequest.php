<?php

namespace App\Http\Requests\Admin\Invoice;

use App\Models\Application;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use Illuminate\Foundation\Http\FormRequest;

class CreateCreditInvoiceRequest extends FormRequest {

    private $invoice;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool {
        $this->invoice = $this->route('invoice');
        return $this->user()->can('create', Invoice::class);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array {
        return [
            'type' => 'required|in:full,part',
            'items' => 'nullable|array',
            'items.*.id' => 'required|integer|distinct',
            'items.*.quantity' => 'required|integer|min:1',
            'extra' => 'nullable|boolean'
        ];
    }

    public function withValidator($validator) {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            if (!$this->invoice->isCreditable()) {
                $validator->errors()->add('help', __('admin/invoices.notCreditable'));
                return;
            }
            if (!$this->validQuantities()) {
                $validator->errors()->add('help', __('admin/invoices.creditQuantityTooHigh'));
                return;
            }

            $credit = -1 * (Invoice::totalWithTax($this->lines()) + $this->extraAmount());
            if ($credit <= 0) {
                $validator->errors()->add('help', __('admin/invoices.creditNothingSelected'));
            } else if (round($credit, 2) > $this->invoice->leftToCredit()) {
                $validator->errors()->add('help', __('admin/invoices.creditTooHigh'));
            }
        });
    }

    private function validQuantities() {
        if ($this->input('type') == 'full') {
            return true;
        }
        $lines = $this->invoice->creditLines->keyBy('id');
        return collect($this->input('items'))->every(function ($item) use ($lines) {
            return $lines->has($item['id']) && $item['quantity'] <= abs($lines[$item['id']]['quantity']);
        });
    }

    private function lines() {
        $selected = collect($this->input('items'))->keyBy('id');
        $full = $this->input('type') == 'full';

        return $this->invoice->creditLines->filter(function ($line) use ($selected, $full) {
            return $full || $selected->has($line['id']);
        })->map(function ($line) use ($selected, $full) {
            $quantity = $full ? abs($line['quantity']) : $selected[$line['id']]['quantity'];
            $line['quantity'] = $line['quantity'] > 0 ? -$quantity : (int) $quantity;
            return $line;
        });
    }

    private function extraAmount() {
        if ($this->input('type') == 'full' || $this->boolean('extra')) {
            return -1 * $this->invoice->extra_amount;
        }
        return 0;
    }

    public function commit() {
        $lines = $this->lines();
        $owner = $this->invoice->owner;
        $isApplication = $owner instanceof Application;

        $credit = new Invoice;
        $credit->credited_invoice_id = $this->invoice->id;
        $credit->prefix = app('settings')->get('registration_year');
        $credit->number = 0;
        $credit->number_datatable = null;
        $credit->tax = $isApplication ? $this->invoice->tax : 0;
        $credit->amount = $isApplication ? Invoice::subtotal($lines) : Invoice::totalWithTax($lines);
        $credit->extra_amount = $this->extraAmount();
        $credit->extra_name = $credit->extra_amount != 0 ? $this->invoice->extra_name : null;
        $owner->invoices()->save($credit);

        foreach ($lines as $line) {
            $invoiceItem = new InvoiceItem;
            $invoiceItem->quantity = $line['quantity'];
            $invoiceItem->name = $line['item'];
            $invoiceItem->unit_price = $line['unitPrice'];
            $invoiceItem->tax = $isApplication ? 0 : $line['tax'];
            $credit->items()->save($invoiceItem);
        }

        return $credit->load('payments');
    }
}
