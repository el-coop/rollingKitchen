<?php

namespace Tests\Feature\Admin\Invoices;

use App\Jobs\SendApplicationInvoice;
use App\Jobs\SendDebtorInvoice;
use App\Models\Accountant;
use App\Models\Admin;
use App\Models\Application;
use App\Models\Debtor;
use App\Models\DeletedInvoiceOwner;
use App\Models\Developer;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Kitchen;
use App\Models\Service;
use App\Models\User;
use App\Models\Worker;
use App\Notifications\InvoiceSent;
use App\Services\InvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CreditInvoiceTest extends TestCase {
    use RefreshDatabase;

    protected $admin;
    protected $developer;
    protected $kitchen;
    protected $worker;
    protected $accountant;
    protected $application;
    protected $service;
    protected $debtor;
    protected $debtorInvoice;
    protected $kitchenInvoice;

    protected function setUp(): void {
        parent::setUp();
        $this->admin = User::factory()->make();
        Admin::factory()->create()->user()->save($this->admin);
        $this->developer = User::factory()->make();
        Developer::factory()->create()->user()->save($this->developer);
        $this->worker = User::factory()->make();
        Worker::factory()->create()->user()->save($this->worker);
        $this->accountant = User::factory()->make();
        Accountant::factory()->create()->user()->save($this->accountant);

        $data = [1 => 'test', 2 => 'test', 3 => 'test', 4 => 'test', 5 => 'test'];
        $this->kitchen = User::factory()->make(['language' => 'nl']);
        Kitchen::factory()->create(['data' => $data])->user()->save($this->kitchen);
        $this->application = Application::factory()->make();
        $this->kitchen->user->applications()->save($this->application);
        $this->service = Service::factory()->create();
        $this->application->services()->attach($this->service, ['quantity' => 2]);

        $this->debtor = Debtor::factory()->create(['language' => 'nl', 'data' => $data]);
        $this->debtorInvoice = $this->invoice($this->debtor, 188, 0, 12931.06, [
            ['name' => 'high', 'quantity' => 1, 'unit_price' => 2916.07, 'tax' => 21],
            ['name' => 'low', 'quantity' => 1, 'unit_price' => 8105.67, 'tax' => 9],
            ['name' => 'none', 'quantity' => 1, 'unit_price' => 567.43, 'tax' => 0],
        ]);
        $this->kitchenInvoice = $this->invoice($this->application, 189, 21, 1700, [
            ['name' => $this->service->name_nl, 'quantity' => 2, 'unit_price' => 100, 'service_id' => $this->service->id],
            ['name' => 'stagingFee', 'quantity' => 1, 'unit_price' => 1500],
        ], 50);
    }

    private function invoice($owner, $number, $tax, $amount, $items, $extraAmount = 0) {
        $invoice = Invoice::factory()->make([
            'number' => $number,
            'tax' => $tax,
            'amount' => $amount,
            'extra_amount' => $extraAmount,
            'extra_name' => $extraAmount ? 'deposit' : null
        ]);
        $owner->invoices()->save($invoice);
        foreach ($items as $item) {
            $invoice->items()->save(InvoiceItem::factory()->make($item));
        }
        return $invoice;
    }

    private function credit($invoice, $data = ['type' => 'full']) {
        return $this->actingAs($this->admin)->postJson(action('Admin\CreditInvoiceController@store', $invoice), $data);
    }

    private function creditDraft($invoice, $data = ['type' => 'full']) {
        return Invoice::find($this->credit($invoice, $data)->assertSuccessful()->json('id'));
    }

    private function updateData($items, $data = []) {
        return array_merge([
            'recipient' => 'customer@example.com',
            'bcc' => 'admin@example.com',
            'subject' => 'subject',
            'message' => 'message',
            'items' => $items,
        ], $data);
    }

    public function test_guest_cant_use_credit_invoices() {
        $login = action('Auth\LoginController@login');
        $this->get(action('Admin\CreditInvoiceController@create', $this->debtorInvoice))->assertRedirect($login);
        $this->post(action('Admin\CreditInvoiceController@store', $this->debtorInvoice))->assertRedirect($login);
        $this->get(action('Admin\CreditInvoiceController@edit', $this->debtorInvoice))->assertRedirect($login);
        $this->patch(action('Admin\CreditInvoiceController@update', $this->debtorInvoice))->assertRedirect($login);
    }

    public function test_other_roles_cant_use_credit_invoices() {
        foreach ([$this->kitchen, $this->worker, $this->accountant] as $user) {
            $this->actingAs($user);
            $this->get(action('Admin\CreditInvoiceController@create', $this->debtorInvoice))->assertForbidden();
            $this->post(action('Admin\CreditInvoiceController@store', $this->debtorInvoice))->assertForbidden();
            $this->get(action('Admin\CreditInvoiceController@edit', $this->debtorInvoice))->assertForbidden();
            $this->patch(action('Admin\CreditInvoiceController@update', $this->debtorInvoice))->assertForbidden();
        }
    }

    public function test_admin_can_see_what_is_left_to_credit() {
        $this->actingAs($this->admin)->get(action('Admin\CreditInvoiceController@create', $this->debtorInvoice))
            ->assertSuccessful()
            ->assertJsonCount(3, 'items')
            ->assertJson(['leftToCredit' => 12931.05, 'extraAmount' => 0]);
    }

    public function test_admin_can_credit_entire_debtor_invoice_as_draft() {
        Queue::fake();

        $credit = $this->creditDraft($this->debtorInvoice);

        $this->assertEquals($this->debtorInvoice->id, $credit->credited_invoice_id);
        $this->assertEquals(0, $credit->number);
        $this->assertNull($credit->number_datatable);
        $this->assertEquals(-12931.05, $credit->total);
        $this->assertEquals([-1, -1, -1], $credit->items->pluck('quantity')->all());
        $this->assertEquals([21, 9, 0], $credit->items->pluck('tax')->all());
        Queue::assertNothingPushed();
    }

    public function test_admin_can_credit_entire_kitchen_invoice_without_changing_the_application() {
        $credit = $this->creditDraft($this->kitchenInvoice);

        $this->assertEquals(-1700, $credit->amount);
        $this->assertEquals(21, $credit->tax);
        $this->assertEquals(-50, $credit->extra_amount);
        $this->assertEquals(-2107, $credit->total);
        $this->assertEquals([$this->service->name_nl, 'Stageld'], $credit->items->pluck('name')->all());
        $this->assertEquals(2, $this->application->fresh()->serviceQuantity($this->service));
        $this->assertEquals([], (new InvoiceService($this->application->fresh()))->getOutstandingItems());
    }

    public function test_admin_can_credit_part_of_an_invoice() {
        $line = $this->kitchenInvoice->items->first();

        $credit = $this->creditDraft($this->kitchenInvoice, [
            'type' => 'part',
            'items' => [['id' => $line->id, 'quantity' => 1]]
        ]);

        $this->assertCount(1, $credit->items);
        $this->assertEquals(-1, $credit->items->first()->quantity);
        $this->assertEquals(-100, $credit->amount);
        $this->assertEquals(0, $credit->extra_amount);
    }

    public function test_admin_can_credit_invoice_of_deleted_kitchen() {
        $owner = DeletedInvoiceOwner::factory()->create();
        $owner->invoices()->save($this->kitchenInvoice);

        $credit = $this->creditDraft($this->kitchenInvoice);

        $this->assertEquals(0, $credit->tax);
        $this->assertEquals([21, 21], $credit->items->pluck('tax')->all());
        $this->assertEquals(-2107, $credit->total);
    }

    public function test_discount_line_is_reversed_in_credit() {
        $invoice = $this->invoice($this->debtor, 190, 0, 90, [
            ['name' => 'line', 'quantity' => 1, 'unit_price' => 100, 'tax' => 0],
            ['name' => 'discount', 'quantity' => -1, 'unit_price' => 10, 'tax' => 0],
        ]);

        $credit = $this->creditDraft($invoice);

        $this->assertEquals([-1, 1], $credit->items->pluck('quantity')->all());
        $this->assertEquals(-90, $credit->total);
    }

    public function test_invoice_cant_be_credited_above_its_total() {
        $this->credit($this->debtorInvoice)->assertSuccessful();
        $this->credit($this->debtorInvoice)->assertJsonValidationErrors('help');
        $this->assertCount(1, $this->debtorInvoice->credits);
    }

    public function test_draft_and_credit_invoices_cant_be_credited() {
        $draft = $this->invoice($this->debtor, 0, 0, 10, [['quantity' => 1, 'unit_price' => 10]]);
        $this->credit($draft)->assertJsonValidationErrors('help');

        $credit = $this->creditDraft($this->debtorInvoice);
        $credit->assignNumber();
        $credit->save();
        $this->credit($credit)->assertJsonValidationErrors('help');
    }

    public function test_part_credit_validation() {
        $line = $this->debtorInvoice->items->first();
        $this->credit($this->debtorInvoice, [])->assertJsonValidationErrors('type');
        $this->credit($this->debtorInvoice, ['type' => 'part'])->assertJsonValidationErrors('help');
        $this->credit($this->debtorInvoice, ['type' => 'part', 'items' => [['id' => $line->id, 'quantity' => 0]]])->assertJsonValidationErrors('items.0.quantity');
        $this->credit($this->debtorInvoice, ['type' => 'part', 'items' => [['id' => $line->id, 'quantity' => 2]]])->assertJsonValidationErrors('help');
        $this->credit($this->debtorInvoice, ['type' => 'part', 'items' => [['id' => $this->kitchenInvoice->items->first()->id, 'quantity' => 1]]])->assertJsonValidationErrors('help');
        $this->assertCount(0, $this->debtorInvoice->credits);
    }

    public function test_credit_form_has_its_own_texts() {
        $credit = $this->creditDraft($this->kitchenInvoice);

        $fields = collect($this->actingAs($this->admin)->get(action('Admin\CreditInvoiceController@edit', $credit))
            ->assertSuccessful()->json())->keyBy('name');

        $this->assertEquals("Creditfactuur {$this->kitchenInvoice->formattedNumber}", $fields['subject']['value']);
        $this->assertEquals('', $fields['message']['value']);
        $this->assertTrue($fields['items']['credit']);
        $this->assertEquals([21 => '21%'], $fields['items']['taxOptions']);
    }

    public function test_admin_can_send_debtor_credit() {
        Queue::fake();
        $credit = $this->creditDraft($this->debtorInvoice);
        $number = Invoice::getNumber();

        $this->actingAs($this->admin)->patchJson(action('Admin\CreditInvoiceController@update', $credit), $this->updateData([
            ['item' => 'high', 'quantity' => -1, 'unitPrice' => 500, 'tax' => 21]
        ], ['send' => true]))->assertSuccessful()->assertJson(['number' => $number, 'total' => -605]);

        $this->assertDatabaseHas('invoices', ['id' => $credit->id, 'number' => $number, 'amount' => -605]);
        Queue::assertPushed(SendDebtorInvoice::class, 1);
    }

    public function test_admin_can_send_kitchen_credit_without_changing_the_application() {
        Queue::fake();
        $credit = $this->creditDraft($this->kitchenInvoice);

        $this->actingAs($this->admin)->patchJson(action('Admin\CreditInvoiceController@update', $credit), $this->updateData([
            ['item' => $this->service->name_nl, 'quantity' => -2, 'unitPrice' => 100]
        ], ['tax' => 0, 'send' => true]))->assertSuccessful()->assertJson(['tax' => 21, 'total' => -242]);

        $this->assertEquals(2, $this->application->fresh()->serviceQuantity($this->service));
        Queue::assertPushed(SendApplicationInvoice::class, 1);
    }

    public function test_saving_credit_draft_doesnt_send_it() {
        Queue::fake();
        $credit = $this->creditDraft($this->debtorInvoice);

        $this->actingAs($this->admin)->patchJson(action('Admin\CreditInvoiceController@update', $credit), [
            'items' => [['item' => 'high', 'quantity' => -1, 'unitPrice' => 500, 'tax' => 21]]
        ])->assertSuccessful()->assertJson(['number' => 0]);

        Queue::assertNothingPushed();
    }

    public function test_credit_update_validation() {
        $credit = $this->creditDraft($this->debtorInvoice);
        $url = action('Admin\CreditInvoiceController@update', $credit);
        $this->actingAs($this->admin);

        $this->patchJson($url, ['items' => [], 'send' => true])->assertJsonValidationErrors(['items', 'recipient', 'subject', 'message']);
        $this->patchJson($url, ['items' => [['item' => 'high', 'quantity' => 1, 'unitPrice' => 5, 'tax' => 21]]])->assertJsonValidationErrors('help');
        $this->patchJson($url, ['items' => [['item' => 'high', 'quantity' => -1, 'unitPrice' => 12931.06, 'tax' => 0]]])->assertJsonValidationErrors('help');
        $this->patchJson(action('Admin\CreditInvoiceController@update', $this->debtorInvoice), [])->assertForbidden();
    }

    public function test_admin_can_preview_credit() {
        $credit = $this->creditDraft($this->debtorInvoice);

        $response = $this->actingAs($this->admin)->patchJson(action('Admin\CreditInvoiceController@update', $credit), [
            'items' => [['item' => 'high', 'quantity' => -1, 'unitPrice' => 500, 'tax' => 21]],
            'file_download' => true
        ])->assertSuccessful();

        $this->assertPdfDownload($response, "{$credit->formattedNumber}.pdf");

        $this->assertEquals(-12931.05, $credit->fresh()->total);
    }

    public function test_credit_pdf_names_the_original_and_has_no_payment_note() {
        $invoice = (new InvoiceService($this->debtor))->generate('2027-190', $this->debtorInvoice->items, ['name' => null, 'amount' => 0], null, null, '2027-188');
        $html = view('vendor.invoices.default', compact('invoice'))->render();

        $this->assertStringContainsString('Creditfactuur', $html);
        $this->assertStringContainsString('2027-188', $html);
        $this->assertNull($invoice->notes);
    }

    public function test_sent_credit_is_mailed() {
        Notification::fake();
        $debtorCredit = $this->creditDraft($this->debtorInvoice);
        $kitchenCredit = $this->creditDraft($this->kitchenInvoice);

        SendDebtorInvoice::dispatchSync($debtorCredit, 'customer@example.com', 'subject', 'message', collect());
        SendApplicationInvoice::dispatchSync($kitchenCredit, 'kitchen@example.com', 'subject', 'message', [], collect());

        Notification::assertSentOnDemandTimes(InvoiceSent::class, 2);
    }

    public function test_credited_invoice_cant_be_deleted_before_its_credit() {
        $credit = $this->creditDraft($this->debtorInvoice);

        foreach ([$this->admin, $this->developer] as $user) {
            $this->actingAs($user)->deleteJson(action('Admin\ApplicationInvoiceController@destroy', $this->debtorInvoice))->assertJsonValidationErrors('help');
        }

        $this->actingAs($this->admin)->deleteJson(action('Admin\ApplicationInvoiceController@destroy', $credit))->assertSuccessful();
        $this->deleteJson(action('Admin\ApplicationInvoiceController@destroy', $this->debtorInvoice))->assertSuccessful();
    }
}
