import { Controller } from '@hotwired/stimulus';

/** Envía el formulario del campo en cuanto cambia (elegir un fichero ya es subirlo). */
export default class extends Controller {
    connect() {
        this.element.addEventListener('change', this.submit);
    }

    disconnect() {
        this.element.removeEventListener('change', this.submit);
    }

    submit = () => this.element.form.requestSubmit();
}
