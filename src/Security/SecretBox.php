<?php

namespace App\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Chiffre les secrets stockés en base (clés API des utilisateurs).
 *
 * Analogie : un coffre-fort. La clé du coffre est dérivée de APP_SECRET : sans elle,
 * une fuite de la base de données ne révèle aucune clé API en clair.
 * Algorithme : XSalsa20-Poly1305 (libsodium), authentifié → toute modification est détectée.
 * ⚠ Si tu changes APP_SECRET, les clés enregistrées deviennent illisibles : les utilisateurs devront les ressaisir.
 */
final class SecretBox
{
    private readonly string $key;

    public function __construct(#[Autowire('%kernel.secret%')] string $appSecret)
    {
        if ($appSecret === '') {
            throw new \LogicException('APP_SECRET est vide : impossible de chiffrer les clés API.');
        }
        // Dérive une clé de 32 octets, propre à cet usage (contexte « balise-secrets »).
        $this->key = sodium_crypto_generichash('balise-secrets|'.$appSecret, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
    }

    public function encrypt(string $plain): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return base64_encode($nonce.sodium_crypto_secretbox($plain, $nonce, $this->key));
    }

    /** Renvoie null si le contenu est illisible (mauvaise clé, donnée altérée). */
    public function decrypt(?string $encrypted): ?string
    {
        if ($encrypted === null || $encrypted === '') {
            return null;
        }
        $raw = base64_decode($encrypted, true);
        if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            return null;
        }
        $nonce = substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $plain = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $nonce, $this->key);

        return $plain === false ? null : $plain;
    }
}
