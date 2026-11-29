import { Controller } from '@hotwired/stimulus';
import { csrfToken } from '../lib/csrf.js';

/** Bouton « Tester la connexion » des réglages. */
export default class extends Controller {
    static targets = ['button', 'result'];
    static values = { url: String };

    async run() {
        this.buttonTarget.disabled = true;
        this.resultTarget.textContent = 'Test en cours…';
        this.resultTarget.dataset.ok = '';
        try {
            const res = await fetch(this.urlValue, { method: 'POST', headers: { 'X-CSRF-Token': csrfToken() } });
            const data = await res.json();
            this.resultTarget.textContent = data.message; this.resultTarget.className = 't-small font-semibold ' + (data.ok ? 'text-success' : 'text-danger');
            
        } catch (e) {
            this.resultTarget.textContent = 'Impossible de joindre le serveur.';
            this.resultTarget.dataset.ok = '0';
        } finally {
            this.buttonTarget.disabled = false;
        }
    }
}
