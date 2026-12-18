<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Invoice\CreateCreditInvoiceRequest;
use App\Http\Requests\Admin\Invoice\UpdateCreditInvoiceRequest;
use App\Models\Invoice;

class CreditInvoiceController extends Controller {

    public function create(Invoice $invoice) {
        return [
            'items' => $invoice->creditLines,
            'extraName' => $invoice->extra_name,
            'extraAmount' => (float) $invoice->extra_amount,
            'leftToCredit' => $invoice->leftToCredit()
        ];
    }

    public function store(CreateCreditInvoiceRequest $request, Invoice $invoice) {
        return $request->commit();
    }

    public function edit(Invoice $invoice) {
        return $invoice->fullData;
    }

    public function update(UpdateCreditInvoiceRequest $request, Invoice $invoice) {
        return $request->commit();
    }
}
