import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['button'];

    connect() {
        this.buttonTarget.hidden = false;
    }

    dismiss() {
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            this.removeNotice();
            return;
        }

        this.element.addEventListener('animationend', () => this.removeNotice(), { once: true });
        this.element.classList.add('notice-dismissed');
    }

    removeNotice() {
        const main = this.element.closest('main');
        this.element.remove();
        if (main) {
            main.tabIndex = -1;
            main.focus({ preventScroll: true });
        }
    }
}
