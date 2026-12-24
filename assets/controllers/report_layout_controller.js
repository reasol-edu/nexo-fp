import { Controller } from '@hotwired/stimulus';
import { getComponent } from '@symfony/ux-live-component';
import { Editor, Extension } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import TextAlign from '@tiptap/extension-text-align';
import { Color, FontSize, TextStyle } from '@tiptap/extension-text-style';
import { Table, TableCell, TableHeader, TableRow } from '@tiptap/extension-table';
import { Plugin } from '@tiptap/pm/state';
import { Decoration, DecorationSet } from '@tiptap/pm/view';
import { icon } from '../utils/rich_text_editor.js';
import 'prosemirror-view/style/prosemirror.min.css';

const BORDER = '1px solid #555555';
const LOGOS = ['logo', 'logo2'];
const FIELD = /\{([a-z0-9_]+)\}/g;

// El formato de una celda va como estilo en línea, que es lo que leen el saneador (ReportLayoutAttributeSanitizer) y el PDF.
const styled = (Cell) => Cell.extend({
    addAttributes() {
        return {
            ...this.parent?.(),
            background: {
                default: null,
                parseHTML: (el) => el.style.backgroundColor || null,
                renderHTML: ({ background }) => (background ? { style: `background-color: ${background}` } : {}),
            },
            border: {
                default: BORDER,
                parseHTML: (el) => (el.style.borderStyle === 'solid' ? BORDER : 'none'),   // null sería «el predeterminado»
                renderHTML: ({ border }) => (border === 'none' ? {} : { style: `border: ${border}` }),
            },
        };
    },
});

/** Resalta los {marcadores}, para que se vea qué rellena la aplicación. */
const FieldMarks = Extension.create({
    name: 'fieldMarks',
    addProseMirrorPlugins() {
        return [new Plugin({
            props: {
                decorations({ doc }) {
                    const marks = [];
                    doc.descendants((node, pos) => {
                        for (const match of node.text?.matchAll(FIELD) ?? []) {
                            marks.push(Decoration.inline(pos + match.index, pos + match.index + match[0].length, { class: 'layout-field' }));
                        }
                    });

                    return DecorationSet.create(doc, marks);
                },
            },
        })];
    },
});

/**
 * El editor del encabezado o el pie de los informes PDF: tablas con celdas combinadas y {marcadores} que rellena la aplicación.
 * Guarda solo, en el componente de ajustes que lo contiene. Volver al heredado es quitar el valor propio, no guardar una copia.
 */
/* stimulusFetch: 'lazy' */
export default class extends Controller {
    static targets = ['editor', 'preview'];
    static values = { key: String, labels: Object, fields: Object, sample: Object, html: String, inherited: String, disabled: Boolean };

    connect() {
        this.controls = [];
        const area = document.createElement('div');
        this.editorTarget.classList.add('rich-box');
        this.editorTarget.append(area);

        this.editor = new Editor({
            element: area,
            editable: !this.disabledValue,
            extensions: [
                StarterKit.configure({
                    heading: false, blockquote: false, bulletList: false, orderedList: false, listItem: false, listKeymap: false,
                    code: false, codeBlock: false, horizontalRule: false, strike: false, link: false, trailingNode: false,
                }),
                TextStyle, Color, FontSize, FieldMarks,
                TextAlign.configure({ types: ['paragraph'], alignments: ['left', 'center', 'right'] }),
                Table.configure({ resizable: !this.disabledValue }), TableRow, styled(TableCell), styled(TableHeader),
            ],
            content: this.htmlValue,
            editorProps: { attributes: { class: 'report-layout', 'aria-label': this.labelsValue.editor, role: 'textbox', 'aria-multiline': 'true' } },
            onUpdate: () => {
                this.preview();
                clearTimeout(this.timer);
                this.timer = setTimeout(() => this.save(), 600);
            },
            onBlur: () => this.save(),
            onTransaction: () => this.refresh(),
        });
        // El editor reescribe a su manera el HTML que recibe: esto es «sin cambios».
        this.saved = this.editor.getHTML();

        if (!this.disabledValue) {
            this.editorTarget.prepend(...this.toolbars());
        }
        this.refresh();
        this.preview();
        this.resize = new ResizeObserver(() => this.fit());
        this.resize.observe(this.previewTarget);
    }

    disconnect() {
        this.save();
        this.resize.disconnect();
        this.editor.destroy();
        this.editorTarget.replaceChildren();
    }

    // ── Guardar ────────────────────────────────────────────────────────────────

    save() {
        clearTimeout(this.timer);
        const html = this.editor.getHTML();
        if (html !== this.saved) {
            this.saved = html;
            this.send(this.editor.isEmpty ? '' : html);
        }
    }

    restore() {
        clearTimeout(this.timer);
        this.editor.commands.setContent(this.inheritedValue, { emitUpdate: false });
        this.saved = this.editor.getHTML();
        this.preview();
        this.send('');
    }

    async send(value) {
        const component = await getComponent(this.element.closest('[data-controller~="live"]'));
        component.action('save', { key: this.keyValue, value });
    }

    // ── Vista previa ───────────────────────────────────────────────────────────

    /** Como en el papel: el ancho y la letra del PDF, reducidos al sitio que haya. */
    preview() {
        const page = document.createElement('div');
        page.className = 'report-layout-page';
        page.innerHTML = this.editor.getHTML();   // solo lleva lo que admite el esquema del editor

        for (const table of page.querySelectorAll('table')) {
            // Los anchos de columna, en píxeles del editor, pasan a ser partes del ancho de la página.
            const cols = [...table.querySelectorAll('col')];
            const widths = cols.map((col) => parseFloat(col.style.width) || 0);
            const total = widths.every((w) => w > 0) ? widths.reduce((a, b) => a + b, 0) : 0;
            cols.forEach((col, i) => { col.style.cssText = total ? `width: ${(widths[i] / total) * 100}%` : ''; });
            table.style.cssText = '';
        }
        const walker = document.createTreeWalker(page, NodeFilter.SHOW_TEXT);
        const texts = [];
        while (walker.nextNode()) {
            texts.push(walker.currentNode);
        }
        for (const text of texts) {
            text.replaceWith(...text.data.split(/(\{[a-z0-9_]+\})/).map((piece) => this.filled(piece)));
        }

        this.previewTarget.replaceChildren(page);
        this.fit();
    }

    filled(piece) {
        const name = piece.slice(1, -1);
        if (!piece.startsWith('{') || !(name in this.sampleValue)) {
            return piece;
        }
        if (!LOGOS.includes(name)) {
            return this.sampleValue[name];
        }
        const logo = document.createElement(this.sampleValue[name] ? 'img' : 'span');
        if (this.sampleValue[name]) {
            logo.src = this.sampleValue[name];
            logo.alt = '';
        } else {
            logo.textContent = this.labelsValue.logo_missing;
        }

        return logo;
    }

    fit() {
        const page = this.previewTarget.firstElementChild;
        const style = getComputedStyle(this.previewTarget);
        const room = this.previewTarget.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
        if (page && room > 0) {
            page.style.zoom = Math.min(1, room / 1032);   // .report-layout-page
        }
    }

    // ── Barra ──────────────────────────────────────────────────────────────────

    toolbars() {
        const L = this.labelsValue;
        const chain = () => this.editor.chain().focus();
        const bar = document.createElement('div');
        bar.className = 'rich-toolbar';
        bar.setAttribute('role', 'toolbar');
        bar.setAttribute('aria-label', L.toolbar);
        this.tableBar = document.createElement('div');
        this.tableBar.className = 'rich-subbar';

        const button = (parent, name, run, active = null) => {
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'rich-btn';
            b.innerHTML = icon(name);
            b.title = L[name];
            b.setAttribute('aria-label', L[name]);
            b.addEventListener('mousedown', (e) => e.preventDefault());   // la zona de escritura conserva la selección
            b.addEventListener('click', run);
            parent.append(b);
            if (active) {
                this.controls.push(() => {
                    b.classList.toggle('is-active', active());
                    b.setAttribute('aria-pressed', String(active()));
                });
            }
        };
        const separator = () => {
            const s = document.createElement('span');
            s.className = 'rich-sep';
            s.setAttribute('aria-hidden', 'true');
            bar.append(s);
        };
        const colour = (parent, label, value, run) => {
            const input = document.createElement('input');
            input.type = 'color';
            input.value = value;
            input.title = label;
            input.setAttribute('aria-label', label);
            input.className = 'rich-color';
            input.addEventListener('input', () => run(input.value));
            parent.append(input);
        };
        const select = (label, options, run) => {
            const s = document.createElement('select');
            s.className = 'rich-select';
            s.setAttribute('aria-label', label);
            s.append(...options.map(([value, text]) => new Option(text, value)));
            s.addEventListener('change', () => run(s));
            bar.append(s);

            return s;
        };

        for (const [mark, toggle] of [['bold', 'toggleBold'], ['italic', 'toggleItalic'], ['underline', 'toggleUnderline']]) {
            button(bar, mark, () => chain()[toggle]().run(), () => this.editor.isActive(mark));
        }
        colour(bar, L.color, '#1f2937', (value) => chain().setColor(value).run());
        const size = select(L.size, [['', L.size_auto], ...[7, 8, 9, 10, 11, 12, 14, 16, 18].map((n) => [`${n}pt`, `${n} pt`])],
            (s) => (s.value ? chain().setFontSize(s.value) : chain().unsetFontSize()).run());
        this.controls.push(() => { size.value = this.editor.getAttributes('textStyle').fontSize ?? ''; });
        separator();
        for (const align of ['left', 'center', 'right']) {
            button(bar, align, () => chain().setTextAlign(align).run(), () => this.editor.isActive({ textAlign: align }));
        }
        separator();
        select(L.field, [['', L.field], ...Object.entries(this.fieldsValue)], (s) => {
            chain().insertContent(`{${s.value}}`).run();
            s.value = '';
        });
        button(bar, 'table', () => chain().insertTable({ rows: 2, cols: 3, withHeaderRow: false }).run());
        separator();
        button(bar, 'restore', () => this.restore());

        // Solo con el cursor dentro de una tabla.
        for (const [name, command] of [
            ['add_row', 'addRowAfter'], ['add_column', 'addColumnAfter'], ['delete_row', 'deleteRow'], ['delete_column', 'deleteColumn'],
            ['merge', 'mergeCells'], ['split', 'splitCell'],
        ]) {
            button(this.tableBar, name, () => chain()[command]().run());
        }
        button(this.tableBar, 'borders', () => this.toggleBorders());
        colour(this.tableBar, L.background, '#f3f0fb', (value) => chain().setCellAttribute('background', value).run());
        button(this.tableBar, 'no_background', () => chain().setCellAttribute('background', null).run());
        button(this.tableBar, 'delete_table', () => chain().deleteTable().run());

        return [bar, this.tableBar];
    }

    refresh() {
        this.controls.forEach((update) => update());
        if (this.tableBar) {
            this.used ||= this.editor.isFocused;   // antes de usarlo, el cursor está en la primera celda sin que nadie lo haya puesto
            this.tableBar.hidden = !this.used || !this.editor.isActive('table');
        }
    }

    /** Todas las líneas de la tabla donde está el cursor, o ninguna. */
    toggleBorders() {
        const { state, view } = this.editor;
        const { $from } = state.selection;
        for (let depth = $from.depth; depth > 0; depth -= 1) {
            const table = $from.node(depth);
            if (table.type.name === 'table') {
                const border = table.firstChild.firstChild.attrs.border === 'none' ? BORDER : 'none';
                const { tr } = state;
                table.descendants((node, pos) => {
                    if ('border' in node.attrs) {
                        tr.setNodeMarkup($from.start(depth) + pos, undefined, { ...node.attrs, border });
                    }
                });
                view.dispatch(tr);

                return;
            }
        }
    }
}
