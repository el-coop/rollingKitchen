<div class="title is-4">@lang('admin/invoices.invoices')</div>
<dynamic-table :columns="[{
    name: 'number_datatable',
    label: '@lang('admin/invoices.number')',
    },{
    name: 'total',
    label: '@lang('admin/invoices.amount')',
    subtype: 'number',
    callback: 'localNumber',
    },{
    name: 'totalPaid',
    label: '@lang('admin/invoices.totalPaid')',
    subType: 'number',
    callback: 'localNumber',
    },{
    name: 'amountLeft',
    label: '@lang('admin/invoices.amountLeft')',
    subType: 'number',
    callback: 'localNumber',
    }]" :init-fields="{{ $debtor->invoices()->with('payments')->get() }}"
               action="{{ action('Admin\DebtorInvoiceController@create', $debtor) }}" :modal="{
			   		width: 1000,
			   		height: '100%',
			   		pivotY: 0,
			   		pivotX: 1
			   }" :form-from-url="true" :delete-allowed="false"
               :form-button-text-callback="(invoice) => invoice.number && invoice.number != 0 ? $translations.saveAndResend : $translations.save"
               :form-url-callback="(invoice) => invoice.credited_invoice_id ? `/admin/invoices/credit/${invoice.id}` : `{{ action('Admin\DebtorInvoiceController@create', $debtor) }}/${invoice.id}`">
    <template #actions="{field, onUpdate, onAdd}">
        <invoice-payments-modal #default="{open}" :field="field" :on-update="onUpdate">
            <button @click="open" class="button is-success">@lang('admin/invoices.managePayments')</button>
        </invoice-payments-modal>
        <credit-invoice-modal v-if="field.number != 0 && !field.credited_invoice_id" #default="{open}"
                              :invoice-id="field.id" :on-create="onAdd">
            <button @click="open" class="button is-info ml-2">@lang('vue.credit')</button>
        </credit-invoice-modal>
    </template>
</dynamic-table>
