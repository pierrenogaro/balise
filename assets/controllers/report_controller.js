import { Controller } from '@hotwired/stimulus';
import { csrfToken } from '../lib/csrf.js';
import { renderRichText } from '../lib/richtext.js';

/** Carte « Bilan du jour » : génération à la demande (et automatique à l'ouverture si le bilan du matin est activé mais pas encore prêt). */
export default class extends Controller {
    static targets = ['output', 'label', 'button', 'empty', 'date', 'error'];
    static values = { url: String, auto: Boolean };

    connect() {
        if (this.autoValue && !window.__baliseReporting) {
            window.__baliseReporting = true;
            this.generate(null, false);
        }
    }

    async generate(event, force = true) {
        this.buttonTarget.disabled = true;
        this.errorTarget.hidden = true;
        const original = this.buttonTarget.textContent;
        this.buttonTarget.textContent = 'Rédaction en cours…';
        try {
            const body = new URLSearchParams({ force: force ? '1' : '0' });
            const res = await fetch(this.urlValue, { method: 'POST', headers: { 'X-CSRF-Token': csrfToken(), 'Content-Type': 'application/x-www-form-urlencoded' }, body });
            const data = await res.json();
            if (!res.ok) throw new Error(data.error || 'Impossible de générer le bilan.');
            renderRichText(this.outputTarget, data.text);
            this.outputTarget.hidden = false;
            this.emptyTarget.hidden = true;
            this.labelTarget.textContent = data.label;
            this.labelTarget.hidden = false;
            this.dateTarget.textContent = 'Généré à l\'instant';
            this.buttonTarget.textContent = 'Actualiser le bilan';
        } catch (e) {
            this.errorTarget.textContent = 'Le bilan n\'a pas pu être généré. ' + e.message;
            this.errorTarget.hidden = false;
            this.buttonTarget.textContent = original;
        } finally {
            this.buttonTarget.disabled = false;
        }
    }
}
