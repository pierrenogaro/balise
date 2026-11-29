<?php

namespace App\Coach;


/** Transforme une description et/ou une photo de repas en estimation chiffrée (JSON validé). */
final class MealAnalyzer
{
    public const ALLOWED_IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    public function __construct(
        private readonly AiClient $ai,
    ) {
    }

    /**
     * @param string|null $imageBase64 contenu de la photo en base64 (jamais stockée)
     *
     * @throws AiException
     */
    public function analyze(AiConfig $config, string $description, ?string $imageBase64 = null, ?string $imageType = null): MealEstimate
    {
        $content = [];
        if ($imageBase64 !== null && $imageType !== null) {
            $content[] = ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $imageType, 'data' => $imageBase64]];
        }
        $content[] = ['type' => 'text', 'text' => $description !== '' ? 'Repas : '.$description : 'Estime le repas visible sur la photo.'];

        $raw = $this->ai->complete($config, CoachPrompts::mealAnalysis(), [['role' => 'user', 'content' => $content]], 400);

        return self::parse($raw);
    }

    /**
     * Valide la réponse de l'IA : on ne fait JAMAIS confiance à un JSON venant d'un modèle.
     *
     * @throws AiException
     */
    public static function parse(string $raw): MealEstimate
    {
        // Le modèle peut entourer le JSON de texte ou de balises : on isole le premier objet {...}.
        if (!preg_match('/\{.*\}/s', $raw, $m)) {
            throw new AiException('L\'IA n\'a pas renvoyé d\'estimation exploitable. Reformulez votre repas.');
        }
        $data = json_decode($m[0], true);
        if (!is_array($data)) {
            throw new AiException('L\'IA n\'a pas renvoyé d\'estimation exploitable. Reformulez votre repas.');
        }
        if (isset($data['erreur'])) {
            throw new AiException('Aucun aliment détecté : décrivez votre repas ou prenez une photo plus nette.');
        }

        $name = isset($data['nom']) && is_string($data['nom']) ? trim($data['nom']) : '';
        $nums = [];
        foreach (['kcal', 'proteines', 'glucides', 'lipides'] as $key) {
            if (!isset($data[$key]) || !is_numeric($data[$key]) || $data[$key] < 0) {
                throw new AiException('L\'estimation reçue est incomplète. Réessayez.');
            }
            $nums[$key] = (float) $data[$key];
        }
        // Garde-fous : des valeurs absurdes trahissent une erreur du modèle.
        if ($name === '' || $nums['kcal'] > 5000 || $nums['proteines'] > 300 || $nums['glucides'] > 600 || $nums['lipides'] > 300) {
            throw new AiException('L\'estimation reçue semble incohérente. Précisez les quantités et réessayez.');
        }

        $advice = isset($data['conseil']) && is_string($data['conseil']) ? mb_substr(trim($data['conseil']), 0, 500) : null;

        return new MealEstimate(mb_substr($name, 0, 120), (int) round($nums['kcal']), round($nums['proteines'], 1), round($nums['glucides'], 1), round($nums['lipides'], 1), $advice);
    }
}
