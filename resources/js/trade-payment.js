const scale = 100000000n;

function fixedPoint(value) {
    if (!/^\d+(?:\.\d{1,8})?$/.test(String(value))) return null;
    const [whole, fraction = ''] = String(value).split('.');
    return BigInt(whole) * scale + BigInt(fraction.padEnd(8, '0'));
}

export default function tradePayment(outstanding, cashiers, cashierId, rateOverride, places = 8) {
    return {
        cashierId,
        rateOverride,

        get cashierOutstanding() {
            const cashier = cashiers[this.cashierId];
            if (!cashier) return '—';
            const override = String(this.rateOverride ?? '').trim();
            if (override && !/^(?:0|[1-9][0-9]{0,15})(?:\.\d{1,8})?$/.test(override)) return '—';
            const rate = fixedPoint(override || cashier.rate);
            const balance = fixedPoint(outstanding);
            if (balance === null || rate === null || rate === 0n || (cashier.sameCurrency && rate !== scale)) return '—';

            // Round down so using the displayed amount cannot overpay by rounding.
            const displayScale = 10n ** BigInt(places);
            const amount = balance * displayScale / rate;
            const fraction = places === 0 ? '' : String(amount % displayScale).padStart(places, '0');
            return `${amount / displayScale}${fraction ? '.' + fraction : ''} ${cashier.code}`;
        },
    };
}
