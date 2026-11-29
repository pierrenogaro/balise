import { Controller } from '@hotwired/stimulus';
import { streamPost } from '../lib/stream.js';
import { renderRichText } from '../lib/richtext.js';

/** Conversation avec le coach : réponses en streaming, rendu sûr et historique côté serveur. */
export default class extends Controller {
    static targets = ['log', 'input', 'send', 'empty'];
    static values = { url: String, history: Array };

    connect() {
        this.history = this.historyValue;
        if (this.history.length === 0) {
            this.addCoach('Bonjour. Prenons le temps de faire le point sur votre préparation.');
            return;
        }
        this.logTarget.replaceChildren();
        this.history.forEach((message) => message.role === 'user' ? this.addUser(message.content) : this.addCoach(message.content));
        if (this.hasEmptyTarget) this.emptyTarget.hidden = true;
    }

    suggest(event) {
        this.inputTarget.value = event.params.text;
        this.submit(event);
    }

    // Entrée envoie, Maj+Entrée saute une ligne.
    key(event) {
        if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
            event.preventDefault();
            this.submit(event);
        }
    }

    grow() {
        const el = this.inputTarget;
        el.style.height = 'auto';
        el.style.height = Math.min(el.scrollHeight, 160) + 'px';
    }

    async submit(event) {
        event.preventDefault();
        const text = this.inputTarget.value.trim();
        if (!text || this.busy) return;
        this.busy = true;
        this.sendTarget.disabled = true;
        this.inputTarget.value = '';
        this.grow();
        if (this.hasEmptyTarget) this.emptyTarget.hidden = true;

        this.history.push({ role: 'user', content: text });
        this.addUser(text);
        const bubble = this.addCoach();
        bubble.textContent = 'Je regarde vos dernières données…';
        bubble.classList.add('msg-status', 'caret');

        try {
            const answer = await streamPost(this.urlValue, { message: text }, (t) => {
                bubble.classList.remove('msg-status');
                renderRichText(bubble, t);
                this.scroll();
            });
            // Si le serveur signale une erreur en cours de route, on ne la garde pas dans l'historique.
            if (answer.includes('\n\nErreur : ')) { this.history.pop(); } else { this.history.push({ role: 'assistant', content: answer }); }
        } catch (e) {
            bubble.classList.remove('msg-status');
            bubble.textContent = 'Je n\'ai pas pu obtenir une réponse. Vous pouvez réessayer.' + (e.message ? ' (' + e.message + ')' : '');
            this.history.pop(); // la question échouée n'est pas gardée : on peut la renvoyer proprement
        } finally {
            bubble.classList.remove('caret');
            this.busy = false;
            this.sendTarget.disabled = false;
            this.inputTarget.focus();
        }
    }

    addUser(text) {
        const el = document.createElement('div');
        el.className = 'msg msg-user reveal';
        el.textContent = text; // textContent : jamais de HTML venant de l'utilisateur
        this.logTarget.appendChild(el);
        this.scroll();
    }

    addCoach(text = '') {
        const el = document.createElement('div');
        el.className = 'msg msg-coach reveal';
        if (text !== '') renderRichText(el, text);
        this.logTarget.appendChild(el);
        this.scroll();
        return el;
    }

    scroll() { window.scrollTo({ top: document.body.scrollHeight, behavior: 'smooth' }); }
}
