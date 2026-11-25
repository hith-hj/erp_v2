const scale = 10n ** 16n;
function decimal(value, places, signed = false) {
    const text = String(value ?? '');
    if (!(new RegExp(`^${signed ? '-?' : ''}(?:0|[1-9][0-9]{0,23})(?:\\.[0-9]{1,${places}})?$`)).test(text)) return null;
    const negative = text.startsWith('-');
    const [whole, fraction = ''] = text.replace('-', '').split('.');
    const result = BigInt(whole) * scale + BigInt(fraction.padEnd(16, '0'));
    return negative ? -result : result;
}
function round(value, divisor) {
    const sign = value < 0n ? -1n : 1n;
    return sign * ((value * sign + divisor / 2n) / divisor);
}
export function valuationAmount(quantity, price, rate) {
    const q = decimal(quantity, 16, true), p = decimal(price, 16), r = decimal(rate, 8);
    return q === null || p === null || r === null || r <= 0n ? null : round(q * p * r, 10n ** 40n);
}
export function formatValuation(amount, places = 3) {
    if (amount === null) return '—';
    const value = round(amount, 10n ** BigInt(8 - places));
    const sign = value < 0n ? '-' : '';
    const absolute = value < 0n ? -value : value;
    const unit = 10n ** BigInt(places);
    return sign + String(absolute / unit) + (places ? '.' + String(absolute % unit).padStart(places, '0') : '');
}
export default function inventoryValuation(rows, currency, currencies, rate, places = 3) {
    return {
        rows, currency: currency ?? '', currencies, rate: rate ?? '1', places,
        amount(id) { const row = this.rows[id]; return valuationAmount(row.quantity, row.price, this.rate); },
        value(id) { return formatValuation(this.amount(id), this.places); },
        get code() { return this.currencies[this.currency] ?? ''; },
        get incomplete() { return !this.currency || Object.keys(this.rows).some(id => this.amount(id) === null); },
        get total() {
            return formatValuation(Object.keys(this.rows).reduce((sum, id) => sum + (this.amount(id) ?? 0n), 0n), this.places);
        },
        changeCurrency() { for (const row of Object.values(this.rows)) row.price = ''; },
    };
}
