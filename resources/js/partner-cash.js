export default function partnerCash(partnerRoles, cashierCurrencies, initial = {}) {
    return {
        partnerRoles, cashierCurrencies,
        partner: initial.partner || '',
        role: initial.role || '',
        cashier: initial.cashier || '',
        currency: initial.currency || '',
        rate: initial.rate || '',
        get roles() { return this.partnerRoles[this.partner] || []; },
        get cashierCurrency() { return this.cashierCurrencies[this.cashier] || ''; },
        get converting() { return !!this.cashierCurrency && !!this.currency && this.currency !== this.cashierCurrency; },
        init() {
            this.partnerChanged();
            if (!this.currency) this.currency = this.cashierCurrency;
            if (!this.converting) this.rate = '';
        },
        partnerChanged() {
            if (this.roles.length === 1) this.role = this.roles[0];
            else if (!this.roles.includes(this.role)) this.role = '';
        },
        cashierChanged() {
            this.currency = this.cashierCurrency;
            this.rate = '';
        },
        currencyChanged() { this.rate = ''; },
    };
}
