<?php

namespace App\Coach;

/** Erreur lors d'un appel au fournisseur d'IA, avec un message affichable. */
final class AiException extends \RuntimeException
{
    public function __construct(public readonly string $userMessage, ?\Throwable $previous = null)
    {
        parent::__construct($userMessage, 0, $previous);
    }
}
