import { exchangeRate, fixedPoint, settlementPreview } from './trade-payment.js';

export default function partnerCash(partnerRoles, cashierCurrencies, initial = {}, currencies = {}, cashBalances = {}, places = 3, kind = 'receipt') {
    return {
        partnerRoles, cashierCurrencies,
        partner: initial.partner || '',
        role: initial.role || '',
        cashier: initial.cashier || '',
        currency: initial.currency || '',
        rate: initial.rate || '',
        amount: initial.amount || '',
        get roles() { return this.partnerRoles[this.partner] || []; },
        get cashierCurrency() { return this.cashierCurrencies[this.cashier] || ''; },
        get converting() { return !!this.cashierCurrency && !!this.currency && this.currency !== this.cashierCurrency; },
        get preview() {
            const source = currencies[this.cashierCurrency], target = currencies[this.currency];
            if (!source || !target) return null;
            return settlementPreview(this.amount, this.rate, exchangeRate(source.rate, target.rate), !this.converting,
                places, source.code, target.code, fixedPoint(cashBalances[this.cashier]), kind === 'receipt' ? 'deposit' : 'withdrawal');
        },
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
