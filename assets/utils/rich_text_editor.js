import { Editor } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import { Placeholder } from '@tiptap/extensions';
import TextAlign from '@tiptap/extension-text-align';
import { Table, TableCell, TableHeader, TableRow } from '@tiptap/extension-table';
import 'prosemirror-view/style/prosemirror.min.css';

/**
 * El editor de texto con formato (Tiptap, el mismo de GestConv+ y ÁTICA Calidad): párrafos, un nivel de título, negrita, cursiva,
 * subrayado, cita, listas, alineación, tablas y enlaces. Escribe solo el HTML que deja pasar el saneador `app.company_contact`
 * (config/packages/html_sanitizer.yaml): si se añade un formato aquí, hay que permitirlo allí o se perderá al guardar.
 *
 * Lo usa el controlador Stimulus `rich-editor`. El aspecto está en app.css (`.rich-*`).
 */

// Trazados de Heroicons (24 px, contorno); el primer valor es el grosor del trazo.
const ICONS = {
    bold: ['2', 'M6.75 3.744h-.753v8.25h7.125a4.125 4.125 0 0 0 0-8.25zm0 0v.38m0 16.122h6.747a4.5 4.5 0 0 0 0-9.001h-7.5v9zm0 0v-.37m0-15.751h6a3.75 3.75 0 1 1 0 7.5h-6m0-7.5v7.5m0 0v8.25m0-8.25h6.375a4.125 4.125 0 0 1 0 8.25H6.75m.747-15.38h4.875a3.375 3.375 0 0 1 0 6.75H7.497zm0 7.5h5.25a3.75 3.75 0 0 1 0 7.5h-5.25z'],
    italic: ['1.5', 'M5.248 20.246H9.05m0 0h3.696m-3.696 0l5.893-16.502m0 0h-3.697m3.697 0h3.803'],
    underline: ['1.5', 'M17.995 3.744v7.5a6 6 0 1 1-12 0v-7.5m-2.25 16.502h16.5'],
    quote: ['1.5', 'M7.5 8.25h9m-9 3H12m-9.75 1.51c0 1.6 1.123 2.994 2.707 3.227q1.694.25 3.423.379c.35.026.67.21.865.501L12 21l2.755-4.132a1.14 1.14 0 0 1 .865-.502a48 48 0 0 0 3.423-.379c1.584-.233 2.707-1.626 2.707-3.228V6.741c0-1.602-1.123-2.995-2.707-3.228A48.4 48.4 0 0 0 12 3c-2.392 0-4.744.175-7.043.513C3.373 3.746 2.25 5.14 2.25 6.741z'],
    bullets: ['1.5', 'M8.25 6.75h12M8.25 12h12m-12 5.25h12M3.75 6.75h.007v.008H3.75zm.375 0a.375.375 0 1 1-.75 0a.375.375 0 0 1 .75 0M3.75 12h.007v.008H3.75zm.375 0a.375.375 0 1 1-.75 0a.375.375 0 0 1 .75 0m-.375 5.25h.007v.008H3.75zm.375 0a.375.375 0 1 1-.75 0a.375.375 0 0 1 .75 0'],
    numbers: ['1.5', 'M8.242 5.992h12m-12 6.003H20.24m-12 5.999h12M4.117 7.495v-3.75H2.99m1.125 3.75H2.99m1.125 0H5.24m-1.92 2.577a1.125 1.125 0 1 1 1.591 1.59l-1.83 1.83h2.16M2.99 15.746h1.125a1.125 1.125 0 0 1 0 2.25H3.74m0-.002h.375a1.125 1.125 0 0 1 0 2.25H2.99'],
    left: ['1.5', 'M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25H12'],
    center: ['1.5', 'M3.75 6.75h16.5M7.5 12h9m-12.75 5.25h16.5'],
    right: ['1.5', 'M3.75 6.75h16.5M3.75 12h16.5M12 17.25h8.25'],
    justify: ['1.5', 'M3.75 5.25h16.5m-16.5 4.5h16.5m-16.5 4.5h16.5m-16.5 4.5h16.5'],
    link: ['1.5', 'M13.19 8.688a4.5 4.5 0 0 1 1.242 7.244l-4.5 4.5a4.5 4.5 0 0 1-6.364-6.364l1.757-1.757m13.35-.622l1.757-1.757a4.5 4.5 0 0 0-6.364-6.364l-4.5 4.5a4.5 4.5 0 0 0 1.242 7.244'],
    table: ['1.5', 'M3.75 4.5h16.5v15H3.75zm0 5h16.5m-16.5 5h16.5M12 4.5v15'],
    clear: ['1.5', 'M6 18L18 6M6 6l12 12'],
    restore: ['1.5', 'M9 15 3 9m0 0 6-6M3 9h12a6 6 0 0 1 0 12h-3'],
    // Heroicons no tiene iconos de edición de tablas: estos siguen su trazo.
    add_row: ['1.5', 'M3.75 4.5h16.5v6.75H3.75zM12 4.5v6.75m0 3v6m-3-3h6'],
    add_column: ['1.5', 'M4.5 3.75h6.75v16.5H4.5zM4.5 12h6.75m3 0h6m-3-3v6'],
    delete_row: ['1.5', 'M3.75 4.5h16.5v6.75H3.75zM12 4.5v6.75M9.75 15l4.5 4.5m0-4.5l-4.5 4.5'],
    delete_column: ['1.5', 'M4.5 3.75h6.75v16.5H4.5zM4.5 12h6.75M15 9.75l4.5 4.5m0-4.5l-4.5 4.5'],
    delete_table: ['1.5', 'm14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0'],
    merge: ['1.5', 'M3.75 4.5h16.5v15H3.75zM6.5 12h4m-1.75-1.75L10.5 12l-1.75 1.75M17.5 12h-4m1.75-1.75L13.5 12l1.75 1.75'],
    split: ['1.5', 'M3.75 4.5h16.5v15H3.75zM12 4.5v15M9.75 12h-3.5m1.5-1.5L6.25 12l1.5 1.5m6.5-1.5h3.5m-1.5-1.5l1.5 1.5-1.5 1.5'],
    borders: ['1.5', 'M3.75 3.75h16.5v16.5H3.75zM12 7.5v.01M12 12v.01m0 4.49v.01M7.5 12v.01m9-.01v.01'],
    no_background: ['1.5', 'M18.364 18.364A9 9 0 0 0 5.636 5.636m12.728 12.728A9 9 0 0 1 5.636 5.636m12.728 12.728L5.636 5.636'],
};

export const icon = (name) => `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" class="rich-icon" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="${ICONS[name][0]}" d="${ICONS[name][1]}"/></svg>`;

/** La dirección de un enlace tal como se escribe: sin esquema, es una dirección web (salvo que sea un correo). */
function linkHref(value) {
    const text = value.trim();
    if (text === '' || /^(https?:|mailto:)/i.test(text)) {
        return text;
    }

    return (/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(text) ? 'mailto:' : 'https://') + text;
}

/**
 * Dibuja el editor (barra y zona de escritura) dentro de `el`.
 *
 * @param {HTMLElement} el
 * @param {{html?: string, placeholder?: string, labels: Record<string, string>, onChange?: (html: string) => void}} options
 *   `labels` son los textos de la barra (traducciones `rich_text.*`); `onChange` recibe el HTML ('' si no hay nada escrito).
 * @returns {{destroy: () => void}}
 */
export function mountRichText(el, { html = '', placeholder = '', labels: L, onChange = () => {} }) {
    el.classList.add('rich-box');
    const toolbar = document.createElement('div');
    toolbar.className = 'rich-toolbar';
    toolbar.setAttribute('role', 'toolbar');
    toolbar.setAttribute('aria-label', L.toolbar);
    const bar = () => {
        const row = document.createElement('div');
        row.className = 'rich-subbar';
        row.hidden = true;

        return row;
    };
    const linkBar = bar();
    const tableBar = bar();
    const area = document.createElement('div');
    el.append(toolbar, linkBar, tableBar, area);

    const editor = new Editor({
        element: area,
        extensions: [
            StarterKit.configure({
                heading: { levels: [2] },
                code: false, codeBlock: false, horizontalRule: false, strike: false, trailingNode: false,
                link: { openOnClick: false, autolink: false, linkOnPaste: true, protocols: ['mailto'], HTMLAttributes: { target: null, rel: 'noopener noreferrer' } },
            }),
            TextAlign.configure({ types: ['heading', 'paragraph'] }),
            Table.configure({ resizable: false }), TableRow, TableHeader, TableCell,
            Placeholder.configure({ placeholder }),
        ],
        content: html,
        editorProps: { attributes: { class: 'rich-content', 'aria-label': L.editor, role: 'textbox', 'aria-multiline': 'true' } },
        onUpdate: ({ editor: e }) => onChange(e.isEmpty ? '' : e.getHTML()),
    });
    const chain = () => editor.chain().focus();

    const makeButton = (content, title, run) => {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'rich-btn';
        b.innerHTML = content;
        b.title = title;
        b.setAttribute('aria-label', title);
        b.addEventListener('mousedown', (e) => e.preventDefault());   // la zona de escritura conserva la selección
        b.addEventListener('click', run);

        return b;
    };
    const makeTextButton = (text, run) => {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'rich-btn rich-btn-text';
        b.textContent = text;
        b.addEventListener('mousedown', (e) => e.preventDefault());
        b.addEventListener('click', run);

        return b;
    };

    const toggles = [];
    const add = (content, title, run, active = null) => {
        const b = makeButton(content, title, run);
        toolbar.append(b);
        if (active !== null) {
            toggles.push({ b, active });
        }
    };
    const separator = () => {
        const s = document.createElement('span');
        s.className = 'rich-sep';
        s.setAttribute('aria-hidden', 'true');
        toolbar.append(s);
    };

    add('<span class="rich-t">T</span>', L.heading, () => chain().toggleHeading({ level: 2 }).run(), () => editor.isActive('heading', { level: 2 }));
    separator();
    add(icon('bold'), L.bold, () => chain().toggleBold().run(), () => editor.isActive('bold'));
    add(icon('italic'), L.italic, () => chain().toggleItalic().run(), () => editor.isActive('italic'));
    add(icon('underline'), L.underline, () => chain().toggleUnderline().run(), () => editor.isActive('underline'));
    separator();
    add(icon('quote'), L.quote, () => chain().toggleBlockquote().run(), () => editor.isActive('blockquote'));
    add(icon('bullets'), L.bullets, () => chain().toggleBulletList().run(), () => editor.isActive('bulletList'));
    add(icon('numbers'), L.numbers, () => chain().toggleOrderedList().run(), () => editor.isActive('orderedList'));
    separator();
    for (const align of ['left', 'center', 'right', 'justify']) {
        add(icon(align), L[align], () => chain().setTextAlign(align).run(), () => editor.isActive({ textAlign: align }));
    }
    separator();

    // La dirección de un enlace se pide en una fila propia bajo la barra.
    const url = document.createElement('input');
    url.type = 'text';
    url.className = 'rich-url';
    url.placeholder = 'https://…';
    url.setAttribute('aria-label', L.url);
    const closeLinkBar = () => {
        linkBar.hidden = true;
        chain().run();
    };
    const applyLink = () => {
        const href = linkHref(url.value);
        if (href === '') {
            chain().extendMarkRange('link').unsetLink().run();
        } else if (editor.state.selection.empty && !editor.isActive('link')) {
            chain().insertContent({ type: 'text', text: url.value.trim(), marks: [{ type: 'link', attrs: { href } }] }).run();
        } else {
            chain().extendMarkRange('link').setLink({ href }).run();
        }
        closeLinkBar();
    };
    url.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' || e.key === 'Escape') {
            e.preventDefault();   // Intro no debe enviar el formulario que contiene el editor
            e.key === 'Enter' ? applyLink() : closeLinkBar();
        }
    });
    linkBar.append(url, makeTextButton(L.apply, applyLink), makeTextButton(L.unlink, () => {
        chain().extendMarkRange('link').unsetLink().run();
        closeLinkBar();
    }));
    add(icon('link'), L.link, () => {
        url.value = editor.getAttributes('link').href || '';
        linkBar.hidden = !linkBar.hidden;
        if (!linkBar.hidden) {
            url.focus();
        }
    }, () => editor.isActive('link'));

    // Las acciones de tabla solo aparecen con el cursor dentro de una.
    add(icon('table'), L.table, () => chain().insertTable({ rows: 3, cols: 2, withHeaderRow: true }).run());
    tableBar.append(
        makeButton(icon('add_row'), L.add_row, () => chain().addRowAfter().run()),
        makeButton(icon('add_column'), L.add_column, () => chain().addColumnAfter().run()),
        makeButton(icon('delete_row'), L.delete_row, () => chain().deleteRow().run()),
        makeButton(icon('delete_column'), L.delete_column, () => chain().deleteColumn().run()),
        makeButton(icon('delete_table'), L.delete_table, () => chain().deleteTable().run()),
    );
    separator();
    add(icon('clear'), L.clear, () => chain().unsetAllMarks().clearNodes().unsetTextAlign().run());

    const refresh = () => {
        toggles.forEach(({ b, active }) => {
            const on = active();
            b.classList.toggle('is-active', on);
            b.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
        tableBar.hidden = !editor.isActive('table');
    };
    editor.on('transaction', refresh);
    refresh();

    return {
        destroy: () => {
            editor.destroy();
            el.replaceChildren();
            el.classList.remove('rich-box');
        },
    };
}
