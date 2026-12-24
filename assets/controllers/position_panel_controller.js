import { Controller } from '@hotwired/stimulus';

/**
 * Abre un enlace en un panel lateral, sobre la página, en vez de ir a él.
 *
 * El formulario va en un marco propio: la página de debajo se redibuja sola con los cambios de los demás (Mercure) y así no
 * puede tocar lo que se está escribiendo. El enlace sigue siendo normal: en pantallas pequeñas, con Ctrl o ⌘, o sin
 * JavaScript, lleva a la página completa.
 *
 * Al guardar emite `position-panel:saved`.
 */
export default class extends Controller {
    static targets = ['dialog', 'frame', 'status'];

    open(event) {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || !window.matchMedia('(min-width: 64rem)').matches) {
            return;
        }
        event.preventDefault();
        const url = new URL(event.currentTarget.href);
        url.searchParams.set('panel', '1');
        this.statusTarget.textContent = '';
        this.dialogTarget.classList.add('is-loading');
        this.dialogTarget.showModal();
        this.navigate(url.href);
    }

    /** Vaciar el marco hace que el propio formulario avise si tiene cambios sin guardar; si se decide seguir, no se cierra. */
    close(event) {
        event?.preventDefault();
        this.navigate('about:blank');
    }

    backdrop(event) {
        if (event.target === this.dialogTarget) {
            this.close(event);
        }
    }

    /** El navegador lo ha cerrado por su cuenta (Chrome, al insistir con Escape). */
    closed() {
        if (this.frameTarget.contentWindow.location.href !== 'about:blank') {
            this.navigate('about:blank');
        }
    }

    /** replace(): el botón «Atrás» no debe pasar por lo que se haya visto en el panel. */
    navigate(url) {
        this.frameTarget.contentWindow.location.replace(url);
    }

    loaded() {
        const page = this.frameTarget.contentDocument;
        if (page === null || page.URL === 'about:blank') {
            this.dialogTarget.close();

            return;
        }

        this.dialogTarget.classList.remove('is-loading');
        const content = page.querySelector('[data-panel]');
        if (content === null) {
            window.location.assign(page.URL);
        } else if (content.dataset.panel === 'saved') {
            this.statusTarget.textContent = content.textContent;
            this.dispatch('saved');
            this.close();
        } else {
            page.addEventListener('click', (event) => event.target.closest('[data-panel-close]') && this.close(event));
            // El teclado de dentro del marco no llega al diálogo. Con un desplegable abierto, Escape cierra solo el desplegable.
            page.addEventListener('keydown', (event) => {
                if (event.key === 'Escape' && !page.querySelector('.dropdown-active')) {
                    this.close(event);
                }
            }, { capture: true });
            page.defaultView.focus();
        }
    }
}
