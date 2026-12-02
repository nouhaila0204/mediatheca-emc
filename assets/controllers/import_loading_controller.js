import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['button'];
    static values = { label: String };

    connect() {
        this.original = this.buttonTarget.textContent;
        this.restore = () => {
            this.buttonTarget.disabled = false;
            this.buttonTarget.textContent = this.original;
            this.element.removeAttribute('aria-busy');
        };
        window.addEventListener('pageshow', this.restore);
    }

    disconnect() {
        window.removeEventListener('pageshow', this.restore);
    }

    submit() {
        this.buttonTarget.disabled = true;
        this.buttonTarget.textContent = this.labelValue;
        this.element.setAttribute('aria-busy', 'true');
    }
}
