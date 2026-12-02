import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['password', 'toggle', 'submit'];

    connect() {
        this.toggleTarget.hidden = false;
        this.restore = () => {
            this.submitTarget.disabled = false;
            this.submitTarget.textContent = 'Se connecter';
            this.element.removeAttribute('aria-busy');
        };
        window.addEventListener('pageshow', this.restore);
    }

    disconnect() {
        window.removeEventListener('pageshow', this.restore);
    }

    toggle() {
        const visible = this.passwordTarget.type === 'password';
        this.passwordTarget.type = visible ? 'text' : 'password';
        this.toggleTarget.textContent = visible ? 'Masquer' : 'Afficher';
        this.toggleTarget.setAttribute('aria-pressed', String(visible));
    }

    submitting() {
        this.submitTarget.disabled = true;
        this.submitTarget.textContent = 'Connexion…';
        this.element.setAttribute('aria-busy', 'true');
    }
}
