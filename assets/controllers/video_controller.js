import { Controller } from '@hotwired/stimulus';

/** Charge la vidéo YouTube seulement quand on clique (respect de la vie privée). */
export default class extends Controller {
    static targets = ['cover'];
    static values = { src: String };

    play() {
        const frame = document.createElement('iframe');
        frame.src = this.srcValue;
        frame.title = 'Tutoriel vidéo Balise';
        frame.allow = 'accelerometer; autoplay; encrypted-media; picture-in-picture; fullscreen';
        frame.allowFullscreen = true;
        frame.referrerPolicy = 'strict-origin-when-cross-origin';
        frame.className = 'absolute inset-0 h-full w-full';
        this.element.appendChild(frame);
        this.coverTarget.remove();
    }
}
