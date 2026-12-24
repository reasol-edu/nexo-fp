import { Controller } from '@hotwired/stimulus';

// Copia el contenido de un campo. Si el navegador no lo permite, lo deja seleccionado para copiarlo a mano.
export default class extends Controller {
    static targets = ['source', 'button'];
    static values  = { copied: String };

    async copy() {
        this.sourceTarget.select();
        try {
            await navigator.clipboard.writeText(this.sourceTarget.value);
            this.buttonTarget.textContent = this.copiedValue;
        } catch {
            this.sourceTarget.focus();
        }
    }
}
