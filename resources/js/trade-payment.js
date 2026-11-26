import { formatTradeAmount } from './trade-lines.js';

const scale = 100000000n;

export function fixedPoint(value) {
    if (!/^\d+(?:\.\d{1,8})?$/.test(String(value))) return null;
    const [whole, fraction = ''] = String(value).split('.');
    return BigInt(whole) * scale + BigInt(fraction.padEnd(8, '0'));
}

export function exchangeRate(source, target) {
    const from = fixedPoint(source), to = fixedPoint(target);
    return from === null || to === null || to === 0n ? null : (from * scale + to / 2n) / to;
}

function settlementRate(override, suggested, sameCurrency) {
    const value = String(override ?? '').trim();
    if (value && !/^(?:0|[1-9][0-9]{0,15})(?:\.\d{1,8})?$/.test(value)) return null;
    const rate = value ? fixedPoint(value) : suggested;
    return rate && (!sameCurrency || rate === scale) ? rate : null;
}

export function settlementPreview(amount, override, suggested, sameCurrency, places, source, target, balance = null, movement = 'withdrawal') {
    const value = String(amount ?? '').trim();
    if (!/^(?:0|[1-9][0-9]{0,15})(?:\.\d{1,8})?$/.test(value)) return null;
    const rate = settlementRate(override, suggested, sameCurrency);
    const cash = fixedPoint(value);
    if (!rate || !cash) return null;
    const converted = (cash * rate + scale / 2n) / scale;
    if (!converted) return null;
    const remainder = balance === null ? null : balance + (movement === 'deposit' ? cash : movement === 'converted' ? -converted : -cash);
    return {
        cash: formatTradeAmount(cash, places) + ' ' + source,
        converted: formatTradeAmount(converted, places) + ' ' + target,
        rate: formatTradeAmount(rate, 8) + ' ' + target + '/' + source,
        remaining: remainder === null || remainder < 0n ? null : formatTradeAmount(remainder, places) + ' ' + (movement === 'converted' ? target : source),
        exceeds: remainder !== null && remainder < 0n,
    };
}

export default function tradePayment(outstanding, cashiers, cashierId, rateOverride, places = 8, target = '', amount = '', returnLines = [], mode = 'credit') {
    return {
        cashierId,
        rateOverride,
        amount,
        mode,
        quantities: Object.fromEntries(returnLines.map(line => [line.id, line.input])),

        get returned() {
            const balance = fixedPoint(outstanding);
            if (balance === null || returnLines.length === 0) return null;
            let total = 0n;
            let selected = false;
            for (const line of returnLines) {
                const input = String(this.quantities[line.id] ?? '').trim();
                if (!input) continue;
                const quantity = fixedPoint(input);
                if (quantity === null) return null;
                if (quantity === 0n) continue;
                const cumulative = fixedPoint(line.returned_quantity) + quantity;
                const original = fixedPoint(line.quantity);
                if (cumulative > original) return null;
                const cumulativeAmount = cumulative === original ? fixedPoint(line.total)
                    : (cumulative * fixedPoint(line.unit_price) + scale / 2n) / scale;
                total += cumulativeAmount - fixedPoint(line.returned_amount);
                selected = true;
            }
            if (!selected) return null;
            const remaining = balance > total ? balance - total : 0n;
            const credit = total > balance ? total - balance : 0n;
            return {
                credit,
                total: formatTradeAmount(total, places) + ' ' + target,
                remaining: formatTradeAmount(remaining, places) + ' ' + target,
                available: formatTradeAmount(credit, places) + ' ' + target,
            };
        },

        get preview() {
            const cashier = cashiers[this.cashierId];
            const balance = returnLines.length ? this.returned?.credit ?? null : fixedPoint(outstanding);
            return cashier && settlementPreview(this.amount, this.rateOverride, fixedPoint(cashier.rate),
                cashier.sameCurrency, places, cashier.code, target, balance, 'converted');
        },

        get cashierOutstanding() {
            const cashier = cashiers[this.cashierId];
            if (!cashier) return '—';
            const rate = settlementRate(this.rateOverride, fixedPoint(cashier.rate), cashier.sameCurrency);
            const balance = fixedPoint(outstanding);
            if (balance === null || rate === null) return '—';

            // Round down so using the displayed amount cannot overpay by rounding.
            const displayScale = 10n ** BigInt(places);
            const amount = balance * displayScale / rate;
            const fraction = places === 0 ? '' : String(amount % displayScale).padStart(places, '0');
            return `${amount / displayScale}${fraction ? '.' + fraction : ''} ${cashier.code}`;
        },
    };
}
