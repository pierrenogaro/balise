import { Controller } from '@hotwired/stimulus';

/**
 * Choix du thème : clair (défaut, « blanc neige »), sombre, ou système.
 * Le choix est mémorisé dans le navigateur (localStorage) ; le layout l'applique avant l'affichage.
 */
export default class extends Controller {
    static targets = ['option'];

    connect() { this.refresh(); }

    choose(event) {
        const value = event.params.value; // light | dark | system
        try { value === 'light' ? localStorage.removeItem('balise-theme') : localStorage.setItem('balise-theme', value); } catch (e) {}
        const dark = value === 'dark' || (value === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
        dark ? document.documentElement.setAttribute('data-theme', 'dark') : document.documentElement.removeAttribute('data-theme');
        this.refresh();
    }

    current() {
        try { return localStorage.getItem('balise-theme') || 'light'; } catch (e) { return 'light'; }
    }

    refresh() {
        const current = this.current();
        this.optionTargets.forEach((el) => {
            const active = el.dataset.themeValueParam === current;
            el.setAttribute('aria-pressed', active ? 'true' : 'false');
            el.classList.toggle('btn-primary', active);
        });
    }
}
