import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static values = { value: Number };

    connect() {
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches || !Number.isFinite(this.valueValue) || this.valueValue === 0) {
            return;
        }

        this.element.setAttribute('aria-label', this.element.textContent.trim());
        const target = this.valueValue;
        const start = performance.now();
        const formatter = new Intl.NumberFormat('fr-MA');
        const draw = (now) => {
            const elapsed = Math.min(1, (now - start) / 620);
            this.element.textContent = formatter.format(Math.round(target * (1 - (1 - elapsed) ** 2)));
            if (elapsed < 1) this.frame = requestAnimationFrame(draw);
        };
        this.frame = requestAnimationFrame(draw);
    }

    disconnect() {
        if (this.frame !== undefined) cancelAnimationFrame(this.frame);
    }
}
