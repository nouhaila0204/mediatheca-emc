import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['segment'];

    highlight(event) {
        const selected = event.currentTarget.dataset.index;
        const hasSegment = this.segmentTargets.some((segment) => segment.dataset.index === selected);
        this.segmentTargets.forEach((segment) => {
            segment.classList.toggle('graph-dimmed', hasSegment && segment.dataset.index !== selected);
        });
    }

    reset() {
        this.segmentTargets.forEach((segment) => segment.classList.remove('graph-dimmed'));
    }
}
