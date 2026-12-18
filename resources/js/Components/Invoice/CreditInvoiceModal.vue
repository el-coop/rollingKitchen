<template>
    <slot :open="open"/>
    <ModalComponent :width="800" :open="modalOpen" @close="modalOpen = false">
        <h4 class="title is-4" v-text="$translations.creditInvoice"/>
        <div v-if="loading" class="has-text-centered">
            <a class="button is-loading"></a>
        </div>
        <template v-else>
            <p class="mb-4" v-text="`${$translations.leftToCredit}: €${localNumber(leftToCredit)}`"/>
            <div class="field">
                <label class="label" v-text="$translations.creditQuestion"/>
                <div class="control">
                    <label class="radio">
                        <input type="radio" value="full" v-model="type">
                        {{ $translations.creditFull }}
                    </label>
                    <label class="radio">
                        <input type="radio" value="part" v-model="type">
                        {{ $translations.creditPart }}
                    </label>
                </div>
            </div>
            <div class="table-container" v-if="type === 'part'">
                <table class="table is-fullwidth">
                    <thead>
                    <tr>
                        <th></th>
                        <th v-text="$translations.quantity"/>
                        <th v-text="$translations.item"/>
                        <th v-text="$translations.unitPrice"/>
                        <th v-text="$translations.vat"/>
                    </tr>
                    </thead>
                    <tbody>
                    <tr v-for="line in lines" :key="line.id">
                        <td><input type="checkbox" v-model="line.selected"></td>
                        <td>
                            <input type="number" class="input" min="1" :max="line.maxQuantity" step="1"
                                   v-model="line.creditQuantity" :disabled="!line.selected">
                        </td>
                        <td v-text="line.item"/>
                        <td v-text="localNumber(line.unitPrice)"/>
                        <td v-text="`${line.tax}%`"/>
                    </tr>
                    <tr v-if="extraAmount !== 0">
                        <td><input type="checkbox" v-model="extra"></td>
                        <td></td>
                        <td v-text="extraName"/>
                        <td v-text="localNumber(extraAmount)"/>
                        <td></td>
                    </tr>
                    </tbody>
                </table>
            </div>
            <p v-if="error" class="help is-danger mb-4" v-text="error"/>
            <button class="button is-fullwidth is-success" type="button" :class="{'is-loading': submitting}"
                    :disabled="submitting || !canSubmit" @click="submit" v-text="$translations.credit"/>
        </template>
    </ModalComponent>
</template>

<script>
import ModalComponent from "../Utilities/ModalComponent";
import DatatableFormatters from "../Utilities/Datatable/DatatableFormatters";

export default {
    name: "CreditInvoiceModal",
    components: {ModalComponent},
    mixins: [DatatableFormatters],
    props: {
        invoiceId: {
            type: Number,
            required: true
        },
        onCreate: {
            type: Function,
            required: true
        }
    },

    data() {
        return {
            modalOpen: false,
            loading: false,
            submitting: false,
            error: '',
            type: 'full',
            lines: [],
            extra: false,
            extraName: '',
            extraAmount: 0,
            leftToCredit: 0
        }
    },

    computed: {
        action() {
            return `/admin/invoices/credit/new/${this.invoiceId}`;
        },
        selectedLines() {
            return this.lines.filter((line) => line.selected);
        },
        canSubmit() {
            return this.type === 'full' || this.extra || this.selectedLines.length > 0;
        }
    },

    methods: {
        async open() {
            this.error = '';
            this.type = 'full';
            this.extra = false;
            this.modalOpen = true;
            this.loading = true;
            try {
                const response = await axios.get(this.action);
                this.lines = response.data.items.map((item) => {
                    const maxQuantity = Math.abs(item.quantity);
                    return {...item, maxQuantity, creditQuantity: maxQuantity, selected: false};
                });
                this.extraName = response.data.extraName;
                this.extraAmount = response.data.extraAmount;
                this.leftToCredit = response.data.leftToCredit;
            } catch (error) {
                this.modalOpen = false;
                this.$toast.error(this.$translations.tryLater, this.$translations.operationFiled);
            }
            this.loading = false;
        },

        async submit() {
            this.submitting = true;
            this.error = '';
            try {
                const response = await axios.post(this.action, {
                    type: this.type,
                    extra: this.extra,
                    items: this.selectedLines.map((line) => {
                        return {id: line.id, quantity: line.creditQuantity};
                    })
                });
                this.modalOpen = false;
                this.$toast.success(this.$translations.creditCreated);
                this.onCreate(response.data);
            } catch (error) {
                if (error.response && error.response.status === 422) {
                    this.error = Object.values(error.response.data.errors)[0][0];
                } else {
                    this.$toast.error(this.$translations.tryLater, this.$translations.operationFiled);
                }
            }
            this.submitting = false;
        }
    }
}
</script>
