import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    static targets = ['panel', 'step'];

    connect() {
        this.current = 0;
        this.show();
    }

    next() {
        const fields = this.panelTargets[this.current].querySelectorAll('input, select');
        for (const field of fields) {
            if (!field.checkValidity()) {
                field.reportValidity();
                return;
            }
        }
        this.current += 1;
        this.show();
    }

    previous() {
        this.current -= 1;
        this.show();
    }

    show() {
        this.panelTargets.forEach((panel, index) => { panel.hidden = index !== this.current; });
        this.stepTargets.forEach((step, index) => { step.classList.toggle('badge-success', index <= this.current); });
    }
}
