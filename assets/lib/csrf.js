// Lit le jeton CSRF placé dans <meta name="csrf-token"> par le layout.
export function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.content ?? '';
}
