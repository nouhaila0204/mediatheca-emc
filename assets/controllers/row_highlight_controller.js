import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static values = { id: Number };

    connect() {
        const row = document.querySelector(`tr[data-id="${this.idValue}"]`);
        if (row) row.classList.add('record-saved');
    }
}
