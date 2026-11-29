import { Controller } from '@hotwired/stimulus';
import { csrfToken } from '../lib/csrf.js';

/**
 * Saisie d'un repas en 2 tapotements : décrire ou photographier → « Analyser » → « Ajouter ».
 * La photo est réduite dans le navigateur (1280 px max) avant l'envoi : plus rapide et moins lourd.
 */
export default class extends Controller {
    static targets = ['description', 'photo', 'photoName', 'analyzeButton', 'error', 'result', 'name', 'kcal', 'protein', 'carbs', 'fat', 'advice', 'summary'];
    static values = { url: String };

    pickPhoto() {
        const file = this.photoTarget.files[0];
        this.photoNameTarget.textContent = file ? file.name : '';
    }

    async analyze(event) {
        event.preventDefault();
        this.errorTarget.hidden = true;
        const description = this.descriptionTarget.value.trim();
        const file = this.photoTarget.files[0];
        if (!description && !file) return this.showError('Décrivez votre repas ou prenez-le en photo.');

        this.analyzeButtonTarget.disabled = true;
        this.analyzeButtonTarget.textContent = 'Analyse en cours…';
        try {
            const form = new FormData();
            form.append('description', description);
            if (file) form.append('photo', await this.shrink(file), 'repas.jpg');
            const res = await fetch(this.urlValue, { method: 'POST', headers: { 'X-CSRF-Token': csrfToken() }, body: form });
            const data = await res.json();
            if (!res.ok) throw new Error(data.error ?? 'Analyse impossible.');
            this.fill(data.meal);
        } catch (e) {
            this.showError(e.message);
        } finally {
            this.analyzeButtonTarget.disabled = false;
            this.analyzeButtonTarget.textContent = 'Analyser';
        }
    }

    fill(m) {
        this.nameTarget.value = m.name;
        this.kcalTarget.value = m.kcal;
        this.proteinTarget.value = m.protein;
        this.carbsTarget.value = m.carbs;
        this.fatTarget.value = m.fat;
        this.adviceTarget.value = m.advice ?? '';
        this.summaryTarget.textContent = `${m.name} : ${m.kcal} kcal · P ${Math.round(m.protein)} g · G ${Math.round(m.carbs)} g · L ${Math.round(m.fat)} g`;
        this.resultTarget.hidden = false;
    }

    showError(message) {
        this.errorTarget.textContent = message;
        this.errorTarget.hidden = false;
    }

    // Réduit l'image via un <canvas> ; si ça échoue, on envoie l'original.
    async shrink(file) {
        try {
            const bitmap = await createImageBitmap(file);
            const scale = Math.min(1, 1280 / Math.max(bitmap.width, bitmap.height));
            const canvas = document.createElement('canvas');
            canvas.width = Math.round(bitmap.width * scale);
            canvas.height = Math.round(bitmap.height * scale);
            canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
            return await new Promise((resolve) => canvas.toBlob((b) => resolve(b ?? file), 'image/jpeg', 0.82));
        } catch (e) {
            return file;
        }
    }
}
