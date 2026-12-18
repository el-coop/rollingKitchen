<?php

namespace Tests\Unit;

use App\Models\Invoice;
use App\Services\IndividualTaxInvoice;
use Tests\TestCase;

class IndividualTaxInvoiceTest extends TestCase {

    private $items = [
        ['quantity' => 1, 'unitPrice' => 2916.07, 'tax' => 21],
        ['quantity' => 1, 'unitPrice' => 8105.67, 'tax' => 9],
        ['quantity' => 1, 'unitPrice' => 567.43, 'tax' => 0],
    ];

    private function invoice($taxType, $tax = null) {
        $invoice = IndividualTaxInvoice::make()->language('nl')->taxType($taxType)->tax($tax);
        foreach ($this->items as $item) {
            $invoice->addItem('test', $item['unitPrice'], $item['quantity'], $item['tax']);
        }
        return $invoice;
    }

    public function test_individual_tax_is_split_per_rate() {
        $invoice = $this->invoice('individual');

        $this->assertSame([21 => '612,37', 9 => '729,51', 0 => '0,00'], $invoice->taxRatesFormatted()->all());
        $this->assertSame('11.589,17', $invoice->subTotalPriceFormatted());
        $this->assertSame('12.931,05', $invoice->totalPriceFormatted());
    }

    public function test_percentage_tax_shows_one_rate() {
        $invoice = $this->invoice('percentage', 21);

        $this->assertSame([21 => '2.433,73'], $invoice->taxRatesFormatted()->all());
        $this->assertSame('14.022,90', $invoice->totalPriceFormatted());
    }

    public function test_stored_total_matches_the_printed_total() {
        $this->assertSame(12931.05, Invoice::totalWithTax($this->items));
    }

    public function test_totals_are_shown_per_rate_on_the_invoice() {
        $html = view('vendor.invoices.default', ['invoice' => $this->invoice('individual')])->render();

        $this->assertStringContainsString('Totaal ex BTW', $html);
        $this->assertStringContainsString('Totaal 21 % BTW', $html);
        $this->assertStringContainsString('Totaal 9 % BTW', $html);
        $this->assertStringContainsString('Totaal 0 % BTW', $html);
        $this->assertStringNotContainsString('Totaal 6 % BTW', $html);
    }
}
