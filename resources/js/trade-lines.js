const scale = 100000000n;
const blank = () => ({ material_id: '', unit_id: '', quantity: '', unit_price: '', price_card_id: '' });

function decimal(value) {
    if (!/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,8})?$/.test(String(value))) return null;
    const [whole, fraction = ''] = String(value).split('.');
    return BigInt(whole) * scale + BigInt(fraction.padEnd(8, '0'));
}

export function formatTradeAmount(value, places = 3) {
    const displayScale = 10n ** BigInt(places);
    const increment = scale / displayScale;
    const displayed = (value + increment / 2n) / increment;
    const whole = displayed / displayScale;
    return places === 0 ? String(whole) : `${whole}.${String(displayed % displayScale).padStart(places, '0')}`;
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

function stockDecimal(value) {
    if (!/^\d+(?:\.\d{1,16})?$/.test(String(value))) return null;
    const [whole, fraction = ''] = String(value).split('.');
    return BigInt(whole) * 10000000000000000n + BigInt(fraction.padEnd(16, '0'));
}

export function availableQuantity(quantity, rate) {
    const stock = stockDecimal(quantity), conversion = decimal(rate);
    if (stock === null || conversion === null || conversion <= 0n) return '—';
    return formatTradeAmount((stock + conversion / 2n) / conversion);
}

export default function tradeLines(initial, materialUnits, stock = null, moneyPlaces = 3, priceCards = {}) {
    return {
        rows: initial.length ? initial : [blank()], materialUnits, priceCards, currencyId: stock?.currencyId ?? '', addCount: 5, gridColumns: 4,
        kind: stock?.kind ?? 'purchase', inventoryId: stock?.inventoryId ?? '',
        materials: stock?.materials ?? {}, availability: stock?.availability ?? {}, loading: false, availabilityError: false, requestSequence: 0,
        materialNames: stock?.materials ?? {}, materialSearch: '',
        init() {
            if (!stock) return;
            this.$watch('kind', () => { this.rows.forEach(row => this.clearCard(row)); this.refreshMaterials(''); });
            this.$watch('currencyId', () => this.rows.forEach(row => this.clearCard(row)));
            this.$watch('inventoryId', () => this.refreshMaterials(''));
        },
        choices() {
            return Object.entries(this.materials).filter(([id]) => this.kind !== 'sale' || (stockDecimal(this.availability[id]) ?? 0n) > 0n)
                .map(([id, name]) => ({ id, name }));
        },
        materialLabel(material) {
            if (this.kind !== 'sale') return material.name;
            const units = this.materialUnits[material.id] ?? [];
            const unit = units.find(unit => unit.default) ?? units[0];
            return `${material.name} · ${availableQuantity(this.availability[material.id] ?? '0', unit?.rate ?? '1')} ${unit?.code ?? ''}`.trim();
        },
        unavailable(row) { return row.material_id && !this.choices().some(material => material.id === row.material_id); },
        available(row) {
            if (this.loading || this.availabilityError) return '—';
            const unit = this.units(row).find(unit => unit.id === row.unit_id);
            return availableQuantity(this.availability[row.material_id] ?? '0', unit?.rate ?? '1');
        },
        exceedsStock(row) {
            if (this.kind !== 'sale' || this.loading || this.availabilityError || !row.material_id) return false;
            const available = stockDecimal(this.availability[row.material_id] ?? '0') ?? 0n;
            let requested = 0n;
            for (const entry of this.rows.filter(entry => entry.material_id === row.material_id)) {
                const unit = this.units(entry).find(unit => unit.id === entry.unit_id);
                const quantity = decimal(entry.quantity), rate = decimal(unit?.rate ?? '');
                if (quantity !== null && rate !== null) requested += quantity * rate;
            }
            return requested > available;
        },
        async refreshMaterials(search = this.materialSearch) {
            this.materialSearch = search;
            const sequence = ++this.requestSequence;
            this.loading = true;
            this.availabilityError = false;
            this.availability = {};
            try {
                const url = new URL(stock.url, window.location.origin);
                url.searchParams.set('kind', this.kind);
                url.searchParams.set('inventory_id', this.inventoryId);
                if (this.materialSearch) url.searchParams.set('search', this.materialSearch);
                [...new Set(this.rows.map(row => row.material_id).filter(Boolean))].forEach((id, index) => {
                    url.searchParams.set(`lines[${index}][material_id]`, id);
                });
                const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' });
                if (!response.ok) throw new Error('Availability request failed');
                const data = await response.json();
                if (sequence !== this.requestSequence) return;
                this.materialUnits = { ...this.materialUnits, ...data.materialUnits };
                this.priceCards = data.priceCards ?? {};
                this.materials = data.materials;
                this.materialNames = { ...this.materialNames, ...data.materials };
                this.availability = data.availability;
            } catch {
                if (sequence === this.requestSequence) this.availabilityError = true;
            } finally {
                if (sequence === this.requestSequence) this.loading = false;
            }
        },
        cardsFor(row) { return (this.priceCards[row.material_id] ?? []).filter(card => card.unit_id === row.unit_id && card.currency_id === this.currencyId); },
        clearCard(row) { if (row.price_card_id) { row.price_card_id = ''; row.unit_price = ''; } },
        selectCard(row) { const card = this.cardsFor(row).find(card => card.id === row.price_card_id); if (card) row.unit_price = card.price; },
        units(row) { return this.materialUnits[row.material_id] ?? []; },
        changeMaterial(row) {
            this.clearCard(row);
            const units = this.units(row);
            row.unit_id = (units.find(unit => unit.default)?.id ?? units[0]?.id) || '';
        },
        lineTotal(row) { const amount = lineAmount(row); return amount === null ? '—' : formatTradeAmount(amount, moneyPlaces); },
        get total() { return formatTradeAmount(this.rows.reduce((sum, row) => sum + (lineAmount(row) ?? 0n), 0n), moneyPlaces); },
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
            const lineBody = this.$refs?.lines;
            const stacked = lineBody && getComputedStyle(lineBody).display === 'block';
            if (stacked && (event.key !== 'Enter' || field.tagName === 'SELECT')) return;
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
