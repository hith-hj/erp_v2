import { formatTradeAmount, lineAmount } from './trade-lines.js';

export default function customerRequestReview({ quantities, prices, currencyId, currencies, availability, stockWarnings, refreshUrl, moneyPlaces }) {
    return {
        prices, currencyId, availability, stockWarnings, busy: false, error: false, alreadyReviewed: false,

        get currencyCode() {
            return currencies[this.currencyId] ?? '';
        },

        get total() {
            let total = 0n;
            for (const [index, quantity] of quantities.entries()) {
                const amount = lineAmount({ quantity, unit_price: (this.prices[index] ?? '').trim() });
                if (amount === null) return null;
                total += amount;
            }
            return quantities.length ? formatTradeAmount(total, moneyPlaces) : null;
        },

        get canAccept() {
            return Boolean(this.currencyCode) && this.total !== null
                && !this.busy && !this.error && !this.alreadyReviewed && Object.keys(this.stockWarnings).length === 0;
        },

        changeCurrency(currencyId) {
            if (this.currencyId && this.currencyId !== currencyId) {
                this.prices = quantities.map(() => '');
            }
            this.currencyId = currencyId;
        },

        async refresh() {
            if (this.busy) return;
            this.busy = true;
            this.error = false;
            try {
                const response = await fetch(refreshUrl, { headers: { Accept: 'application/json' }, cache: 'no-store' });
                if (!response.ok) throw new Error('Availability request failed');
                const data = await response.json();
                this.availability = data.availability;
                this.stockWarnings = data.stockWarnings;
                this.alreadyReviewed = data.status !== 'submitted';
            } catch {
                this.error = true;
            } finally {
                this.busy = false;
            }
        },
    };
}
