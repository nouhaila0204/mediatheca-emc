import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static values = { at: String };

    connect() {
        this.update();
        this.timer = window.setInterval(() => this.update(), 1000);
    }

    disconnect() {
        window.clearInterval(this.timer);
    }

    update() {
        const remaining = Math.max(0, Math.ceil((Date.parse(this.atValue) - Date.now()) / 1000));
        const hours = Math.floor(remaining / 3600);
        const minutes = Math.floor((remaining % 3600) / 60);
        const seconds = remaining % 60;
        this.element.textContent = remaining > 0
            ? ` · ${hours} h ${minutes} min ${seconds} s restantes`
            : ' · Délai écoulé';
    }
}
