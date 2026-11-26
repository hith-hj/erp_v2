const unit = 100000000n;
function amount(value) {
    const text = String(value ?? '');
    if (!/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,8})?$/.test(text)) return 0n;
    const [whole, fraction = ''] = text.split('.');
    return BigInt(whole) * unit + BigInt(fraction.padEnd(8, '0'));
}
function format(value) {
    return `${value / unit}.${String(value % unit).padStart(8, '0')}`;
}
export default function ledgerEntries(choices, saved, cashier) {
    return {
        choices, rows: [], nextId: 0, count: 1, currency: '', cashier: cashier ?? '', busy: false,
        init() {
            this.currency = choices.cashiers.find(item => item.id === cashier)?.currency_id ?? choices.currencies[0]?.id ?? '';
            for (const row of saved ?? []) this.rows.push({ ...row, id: this.nextId++ });
            if (!this.rows.length) this.add();
        },
        add(requested = this.count) {
            const count = Math.min(50 - this.rows.length, Math.max(1, Math.floor(Number(requested) || 1)));
            for (let index = 0; index < count; index++) {
                this.rows.push({ id: this.nextId++, account: '', cashier_id: cashier ?? '', currency_id: this.currency,
                    debit: '', credit: '', reason: '', contributor_name: '' });
            }
        },
        remove(id) { if (this.rows.length > 1) this.rows = this.rows.filter(row => row.id !== id); },
        changeCashier() {
            this.currency = this.choices.cashiers.find(item => item.id === this.cashier)?.currency_id ?? this.currency;
            this.rows.forEach(row => row.currency_id = this.currency);
        },
        get totals() {
            return this.choices.currencies.map(currency => {
                const rows = this.choices.cashiers.find(item => item.id === this.cashier)?.currency_id === currency.id ? this.rows : [];
                return { code: currency.code, debit: format(rows.reduce((sum, row) => sum + amount(row.debit), 0n)),
                    credit: format(rows.reduce((sum, row) => sum + amount(row.credit), 0n)), visible: rows.length > 0 };
            }).filter(total => total.visible);
        },
        navigate(event) {
            if (['ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight'].includes(event.key) && !event.altKey && !event.ctrlKey && !event.metaKey) {
                const cell = event.target.closest('td');
                if (!cell) return;
                const rows = [...event.currentTarget.querySelectorAll('tr')];
                const current = rows.indexOf(cell.parentElement);
                const column = cell.cellIndex;
                const rtl = document.documentElement.dir === 'rtl';
                const vertical = event.key === 'ArrowUp' || event.key === 'ArrowDown';
                const step = vertical ? (event.key === 'ArrowDown' ? 1 : -1) : ((event.key === 'ArrowRight' ? 1 : -1) * (rtl ? -1 : 1));
                const targetRow = rows[current + (vertical ? step : 0)];
                let targetColumn = column + (vertical ? 0 : step);
                let target;
                while (targetRow && targetColumn >= 0 && targetColumn < targetRow.cells.length) {
                    target = targetRow.cells[targetColumn].querySelector('input:not([type="hidden"]):not(:disabled),select:not(:disabled)');
                    if (target || vertical) break;
                    targetColumn += step;
                }
                event.preventDefault();
                target?.focus();
                return;
            }
            if (event.key !== 'Enter' || !event.target.matches('input')) return;
            event.preventDefault();
            const inputs = [...event.currentTarget.querySelectorAll('input,select,textarea')].filter(input => !input.disabled && input.type !== 'hidden');
            const next = inputs[inputs.indexOf(event.target) + 1];
            if (next) next.focus();
            else if (this.rows.length < 50) {
                const body = event.currentTarget;
                this.add(1);
                this.$nextTick(() => body.querySelector('tr:last-of-type input[role="combobox"]')?.focus());
            }
        },
    };
}
