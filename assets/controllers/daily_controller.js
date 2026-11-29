import { Controller } from '@hotwired/stimulus';
import { streamPost } from '../lib/stream.js';
import { renderRichText } from '../lib/richtext.js';

/** Bouton « Conseil du jour » : la réponse arrive en direct dans la carte. */
export default class extends Controller {
    static targets = ['button', 'output'];
    static values = { url: String };

    async load() {
        this.buttonTarget.disabled = true;
        this.outputTarget.hidden = false;
        this.outputTarget.textContent = 'Je regarde vos dernières données…';
        this.outputTarget.classList.add('caret', 'msg-status');
        try {
            await streamPost(this.urlValue, {}, (t) => {
                this.outputTarget.classList.remove('msg-status');
                renderRichText(this.outputTarget, t);
            });
        } catch (e) {
            this.outputTarget.classList.remove('msg-status');
            this.outputTarget.textContent = 'Je n\'ai pas pu obtenir une réponse. Vous pouvez réessayer. (' + e.message + ')';
        } finally {
            this.outputTarget.classList.remove('caret');
            this.buttonTarget.disabled = false;
        }
    }
}
