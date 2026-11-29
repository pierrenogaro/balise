import { Controller } from '@hotwired/stimulus';
import * as Turbo from '@hotwired/turbo';
import { csrfToken } from '../lib/csrf.js';

/**
 * Synchronise Intervals.icu à l'ouverture de l'app quand le cache date de plus de 15 min.
 * Puis recharge la page en douceur pour afficher les nouvelles données.
 */
export default class extends Controller {
    static values = { url: String, stale: Boolean };
    static targets = ['pill'];

    connect() {
        if (!this.staleValue) return;
        // Une seule tentative par chargement de page (évite les boucles si la synchro échoue).
        if (window.__baliseSyncing) return;
        window.__baliseSyncing = true;
        this.run();
    }

    async run() {
        if (this.hasPillTarget) this.pillTarget.hidden = false;
        try {
            const res = await fetch(this.urlValue, { method: 'POST', headers: { 'X-CSRF-Token': csrfToken() } });
            const data = await res.json();
            if (data.status === 'ok') {
                Turbo.visit(window.location.href, { action: 'replace' });
                return;
            }
        } catch (e) { /* hors-ligne : on garde le cache */ }
        window.__baliseSyncing = false;
        if (this.hasPillTarget) this.pillTarget.hidden = true;
    }
}
