import { Controller } from '@hotwired/stimulus';

/** Bouton « afficher / masquer » du mot de passe (icônes Lucide eye / eye-off déjà présentes dans le HTML). */
export default class extends Controller {
    static targets = ['input', 'on', 'off', 'button'];

    toggle() {
        const show = this.inputTarget.type === 'password';
        this.inputTarget.type = show ? 'text' : 'password';
        this.onTarget.hidden = show;
        this.offTarget.hidden = !show;
        this.buttonTarget.setAttribute('aria-label', show ? 'Masquer le mot de passe' : 'Afficher le mot de passe');
        this.buttonTarget.setAttribute('aria-pressed', show ? 'true' : 'false');
    }
}
