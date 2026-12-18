@extends('layouts.dashboard')

@section('title', __('admin/invoices.invoices'))

@section('content')
	<div>
		@component('components.datatable')
            @slot('deleteButton', true)
            @slot('filters',$filters)
			@slot('editWidth',1000)
			<template #default="{object, onUpdate}">
				<template v-if="object">
					<div class="title is-7 has-text-centered">
						<component
								:is="object.owner_type.substring(11).toLowerCase() === 'deletedinvoiceowner' ? 'div' : 'a'"
								:href="`/admin/${object.owner_type.substring(11).toLowerCase()}s/${object.owner_id}`">
							<span class="is-size-3" v-text="object.name"></span>
							<font-awesome-icon icon="link"
											   v-if="object.owner_type.substring(11).toLowerCase() !== 'deletedinvoiceowner'"></font-awesome-icon>
						</component>
					</div>
					<dynamic-form
							:url="object.credited_invoice_id ? `{{Request::url() }}/credit/${object.id}` : `{{Request::url() }}/${object.owner_type.substring(11).toLowerCase()}/${object.owner_id}/${object.id}`"
							:on-data-update="onUpdate"
							:button-text="object.number != 0 ? $translations.saveAndResend : $translations.save"></dynamic-form>
					<div class="mt-4">
                        <invoice-payments-modal #default="{open}" :from-url="true" :on-update="onUpdate" :field="object">
			    			<button class="button is-fullwidth is-success"
		    						@click="open">
	    						@lang('admin/invoices.managePayments')
    						</button>
                        </invoice-payments-modal>
					</div>
					<div class="mt-4" v-if="object.number != 0 && !object.credited_invoice_id">
						<credit-invoice-modal #default="{open}" :invoice-id="object.id" :on-create="onUpdate">
							<button class="button is-fullwidth is-info" @click="open">
								@lang('vue.creditInvoice')
							</button>
						</credit-invoice-modal>
					</div>
				</template>
			</template>
		@endcomponent
	</div>

@endsection
