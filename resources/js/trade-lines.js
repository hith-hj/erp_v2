const scale = 100000000n;
const blank = () => ({ material_id: '', unit_id: '', quantity: '', unit_price: '' });

function decimal(value) {
    if (!/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,8})?$/.test(String(value))) return null;
    const [whole, fraction = ''] = String(value).split('.');
    return BigInt(whole) * scale + BigInt(fraction.padEnd(8, '0'));
}

function format(value) {
    const displayed = (value + 50000n) / 100000n;
    return `${displayed / 1000n}.${String(displayed % 1000n).padStart(3, '0')}`;
}

export function lineAmount(row) {
    const quantity = decimal(row.quantity), price = decimal(row.unit_price);
    return quantity === null || price === null ? null : (quantity * price + scale / 2n) / scale;
}

export function gridDestination(key, row, column, count, rtl = false, columns = 4) {
    if (key === 'ArrowUp') row--;
    else if (key === 'ArrowDown' || key === 'Enter') row++;
    else if (key === 'ArrowLeft') column += rtl ? 1 : -1;
    else if (key === 'ArrowRight') column += rtl ? -1 : 1;
    else return null;
    return row >= 0 && row < count && column >= 0 && column < columns ? [row, column] : null;
}

export default function tradeLines(initial, materialUnits) {
    return {
        rows: initial.length ? initial : [blank()], materialUnits, addCount: 5, gridColumns: 4,
        units(row) { return this.materialUnits[row.material_id] ?? []; },
        changeMaterial(row) {
            const units = this.units(row);
            row.unit_id = (units.find(unit => unit.default)?.id ?? units[0]?.id) || '';
        },
        lineTotal(row) { const amount = lineAmount(row); return amount === null ? '—' : format(amount); },
        get total() { return format(this.rows.reduce((sum, row) => sum + (lineAmount(row) ?? 0n), 0n)); },
        add(count = 1) {
            const start = this.rows.length;
            const amount = Math.min(100 - start, Math.max(1, Math.min(30, Number(count) || 1)));
            for (let i = 0; i < amount; i++) this.rows.push(blank());
            this.$nextTick(() => this.focus(start, 0));
        },
        remove(index) {
            this.rows.splice(index, 1);
            if (!this.rows.length) this.rows.push(blank());
            this.$nextTick(() => this.focus(Math.min(index, this.rows.length - 1), 0));
        },
        focus(row, column) {
            const field = this.$refs.lines.querySelector(`[data-row="${row}"][data-column="${column}"]`);
            field?.focus();
            if (field?.tagName === 'INPUT') field.select();
        },
        navigate(event) {
            const field = event.target;
            if (!field.matches('[data-column]') || event.altKey || event.ctrlKey || event.metaKey || event.isComposing) return;
            // F2 restores native select/caret interaction; Escape returns to grid navigation.
            if (event.key === 'F2') { field.dataset.editing = 'true'; event.preventDefault(); return; }
            if (event.key === 'Escape') { delete field.dataset.editing; event.preventDefault(); return; }
            if (field.dataset.editing) return;
            if (!['ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight', 'Enter'].includes(event.key)) return;
            event.preventDefault();
            const row = Number(field.dataset.row), column = Number(field.dataset.column);
            if (event.key === 'Enter' && row === this.rows.length - 1 && this.rows.length < 100) {
                this.rows.push(blank());
                this.$nextTick(() => this.focus(row + 1, column));
                return;
            }
            const destination = gridDestination(event.key, row, column, this.rows.length, getComputedStyle(this.$refs.lines).direction === 'rtl', this.gridColumns);
            if (destination) this.focus(...destination);
        },
    };
}
