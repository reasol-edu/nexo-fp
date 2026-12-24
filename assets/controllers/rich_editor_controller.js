import { Controller } from '@hotwired/stimulus';
import { mountRichText } from '../utils/rich_text_editor.js';

/**
 * Un campo de texto con formato: el editor sobre un textarea oculto que guarda el HTML, de modo que el formulario lo envía
 * como cualquier otro campo.
 */
/* stimulusFetch: 'lazy' */
export default class extends Controller {
    static targets = ['editor', 'input'];
    static values  = { placeholder: String, labels: Object };

    connect() {
        this.rich = mountRichText(this.editorTarget, {
            html: this.inputTarget.value.trim(),
            placeholder: this.placeholderValue,
            labels: this.labelsValue,
            onChange: (html) => {
                this.inputTarget.value = html;
                this.inputTarget.dispatchEvent(new Event('input', { bubbles: true }));
            },
        });
    }

    disconnect() {
        this.rich?.destroy();
        this.rich = null;
    }
}
