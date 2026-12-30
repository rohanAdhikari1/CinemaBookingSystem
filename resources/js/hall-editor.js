const MAX_ROWS = 40;
const MAX_CELLS = 40;
const GAP_WIDTH = 2;

const gap = () => ({ id: null, type: null, active: true });
const seat = (type) => ({ id: null, type, active: true });

/** Two equal blocks of seats around a middle aisle. */
const splitRow = (seats, type = 'standard') => {
    const half = Array.from({ length: seats / 2 }, () => type);

    return { shift: 0, cells: [...half.map(seat), gap(), ...half.map(seat)] };
};

const shapes = {
    straight: () => [{ name: '', rows: Array.from({ length: 8 }, () => splitRow(12)) }],
    fan: () => [{ name: '', rows: Array.from({ length: 9 }, (_, y) => splitRow(8 + 2 * Math.floor(y / 2))) }],
    balcony: () => [
        { name: 'Ground floor', rows: Array.from({ length: 8 }, () => splitRow(14)) },
        { name: 'Balcony', rows: Array.from({ length: 3 }, () => splitRow(12, 'premium')) },
    ],
};

document.addEventListener('alpine:init', () => {
    window.Alpine.data('hallEditor', ({ rows, locked, widths }) => ({
        sections: [],
        selected: null,
        locked,
        tool: locked ? 'broken' : 'standard',
        history: [],
        painting: false,
        fillsGaps: false,
        usedMouse: false,
        dirty: false,

        init() {
            this.sections = rows.length ? this.fromSaved(rows) : shapes.straight();
        },

        /** Saved seats only have positions. Rebuild the aisles, and each row's shift from the widest row's centre. */
        fromSaved(savedRows) {
            const sections = [];
            const measured = savedRows.map(({ seats }) => {
                const cells = [];
                let next = seats[0].x;

                seats.forEach(({ id, x, type, active }) => {
                    for (; next < x; next += GAP_WIDTH) {
                        cells.push(gap());
                    }

                    cells.push({ id, type, active });
                    next = x + widths[type];
                });

                return { cells, offset: seats[0].x, width: next - seats[0].x };
            });
            const widest = measured.reduce((a, b) => (b.width > a.width ? b : a));

            measured.forEach(({ cells, offset, width }, index) => {
                const name = savedRows[index].section ?? '';

                if (sections.at(-1)?.name !== name) {
                    sections.push({ name, rows: [] });
                }

                sections.at(-1).rows.push({ cells, shift: offset - widest.offset - Math.floor((widest.width - width) / 2) });
            });

            return sections;
        },

        get allRows() {
            return this.sections.flatMap((section) => section.rows);
        },

        get row() {
            return this.selected ? this.sections[this.selected.s]?.rows[this.selected.r] : undefined;
        },

        get rowLabel() {
            return this.selected ? this.label(this.selected.s, this.selected.r) : '';
        },

        get totals() {
            const totals = { standard: 0, premium: 0, recliner: 0, sofa: 0, broken: 0 };

            this.allRows
                .flatMap((row) => row.cells)
                .filter((cell) => cell.type)
                .forEach((cell) => totals[cell.active ? cell.type : 'broken']++);

            return { ...totals, sale: totals.standard + totals.premium + totals.recliner + totals.sofa };
        },

        /** Row letters from the screen back, skipping empty rows. Must match SaveHall::rowLabel(). */
        label(s, r) {
            const row = this.sections[s].rows[r];

            if (!row.cells.some((cell) => cell.type)) {
                return '';
            }

            const index = [...this.sections.slice(0, s).flatMap((section) => section.rows), ...this.sections[s].rows.slice(0, r)].filter((before) =>
                before.cells.some((cell) => cell.type),
            ).length;
            const letter = String.fromCharCode(65 + (index % 26));

            return index < 26 ? letter : `A${letter}`;
        },

        cellWidth(cell) {
            return cell.type ? widths[cell.type] : GAP_WIDTH;
        },

        rowWidth(row) {
            return row.cells.reduce((width, cell) => width + this.cellWidth(cell), 0);
        },

        /** Empty half-seat steps before a row, with every row centred on the same line and then shifted. */
        offset(row) {
            const widest = Math.max(...this.allRows.map((other) => this.rowWidth(other)));
            const place = (other) => Math.floor((widest - this.rowWidth(other)) / 2) + other.shift;

            return place(row) - Math.min(...this.allRows.map(place));
        },

        look(cell) {
            if (!cell.type) {
                return 'gap';
            }

            return cell.active ? cell.type : 'broken';
        },

        number(row, c) {
            return row.cells.slice(0, c + 1).filter((cell) => cell.type).length;
        },

        describe(s, r, c) {
            const row = this.sections[s].rows[r];
            const cell = row.cells[c];

            return cell.type ? `${this.label(s, r)}${this.number(row, c)}, ${this.look(cell)}` : `Aisle in row ${this.label(s, r) || r + 1}`;
        },

        remember() {
            this.history.push(JSON.stringify(this.sections));
            this.history = this.history.slice(-50);
            this.dirty = true;
        },

        undo() {
            if (this.history.length) {
                this.sections = JSON.parse(this.history.pop());

                if (!this.row) {
                    this.selected = null;
                }
            }
        },

        useShape(name) {
            this.remember();
            this.selected = null;
            this.sections = shapes[name]();
        },

        /** Aisles stay open unless the stroke began on one, so dragging across a row keeps them. */
        begin(cells) {
            this.remember();
            this.fillsGaps = cells.every((cell) => !cell.type);
        },

        paint(cell) {
            if (!cell.type && (this.locked || !this.fillsGaps)) {
                return;
            }

            if (this.tool === 'gap') {
                Object.assign(cell, gap());
            } else if (this.tool === 'broken') {
                cell.active = !cell.type;
            } else {
                Object.assign(cell, { type: this.tool, active: true });
            }
        },

        startStroke(event, cell) {
            this.usedMouse = event.pointerType === 'mouse';

            if (this.usedMouse && event.button === 0) {
                this.begin([cell]);
                this.painting = true;
                this.paint(cell);
            }
        },

        continueStroke(cell) {
            if (this.painting) {
                this.paint(cell);
            }
        },

        /** Touch and keyboard. The mouse has already painted on pointerdown. */
        press(event, cell) {
            if (event.detail === 0 || !this.usedMouse) {
                this.begin([cell]);
                this.paint(cell);
            }
        },

        select(s, r) {
            this.selected = this.selected?.s === s && this.selected?.r === r ? null : { s, r };
        },

        fillRow() {
            this.begin(this.row.cells);
            this.row.cells.forEach((cell) => this.paint(cell));
        },

        addSeat() {
            if (this.row.cells.length < MAX_CELLS) {
                this.remember();
                this.row.cells.push(seat(this.row.cells.findLast((cell) => cell.type)?.type ?? 'standard'));
            }
        },

        removeSeat() {
            if (this.row.cells.length > 1) {
                this.remember();
                this.row.cells.pop();
            }
        },

        move(steps) {
            this.remember();
            this.row.shift += steps;
        },

        align(side) {
            const widest = Math.max(...this.allRows.map((row) => this.rowWidth(row)));
            const spare = widest - this.rowWidth(this.row);

            this.remember();
            this.row.shift = { left: -Math.floor(spare / 2), centre: 0, right: Math.ceil(spare / 2) }[side];
        },

        /** Add a row behind the given one, with the same seats. */
        copyRow(s, r) {
            if (this.allRows.length < MAX_ROWS) {
                this.remember();
                const { shift, cells } = this.sections[s].rows[r];
                this.sections[s].rows.splice(r + 1, 0, { shift, cells: cells.map((cell) => ({ ...cell, id: null, active: true })) });
                this.selected = { s, r: r + 1 };
            }
        },

        removeRow() {
            if (this.allRows.length > 1) {
                const { s, r } = this.selected;

                this.remember();
                this.sections[s].rows.splice(r, 1);
                this.sections = this.sections.filter((section) => section.rows.length);
                this.selected = null;
            }
        },

        addSection() {
            if (this.allRows.length < MAX_ROWS) {
                this.remember();
                this.sections[0].name ||= 'Ground floor';
                this.sections.push({ name: 'Balcony', rows: [splitRow(12)] });
            }
        },

        plan() {
            return this.sections.flatMap((section) =>
                section.rows
                    .map((row) => {
                        let x = this.offset(row) + 1;

                        return {
                            section: section.name.trim() || null,
                            seats: row.cells.flatMap((cell) => {
                                const position = x;
                                x += this.cellWidth(cell);

                                return cell.type ? [{ id: cell.id, x: position, type: cell.type, active: cell.active }] : [];
                            }),
                        };
                    })
                    .filter((row) => row.seats.length),
            );
        },

        async save() {
            this.dirty = false;
            const saved = await this.$wire.save(this.plan());
            this.dirty = !saved;
        },
    }));
});
