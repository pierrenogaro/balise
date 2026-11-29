<?php

namespace App\Controller;

use App\Coach\AiClient;
use App\Coach\AiException;
use App\Coach\CoachContextBuilder;
use App\Coach\CoachPrompts;
use App\Entity\CoachMessage;
use App\Repository\CoachMessageRepository;
use App\Repository\ProfileRepository;
use App\Security\CredentialsProvider;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

/** Coach IA : chat en streaming + « conseil du jour ». */
final class CoachController extends AbstractAppController
{
    private const MAX_MESSAGES = 20;
    private const MAX_CHARS = 2000;

    public function __construct(
        private readonly AiClient $ai,
        private readonly CoachContextBuilder $context,
        private readonly CoachMessageRepository $messages,
        private readonly ProfileRepository $profiles,
        private readonly CredentialsProvider $credentials,
        private readonly RateLimiterFactoryInterface $aiLimiter,
        private readonly EntityManagerInterface $em,
    ) {
    }

    private const SUGGESTIONS = [
        'Comment évolue ma récupération ?',
        'Quelle séance serait adaptée aujourd\'hui ?',
        'Que retenir de ma dernière semaine ?',
        'Comment organiser ma prochaine sortie ?',
    ];

    #[Route('/coach', name: 'app_coach', methods: ['GET'])]
    public function index(): Response
    {
        $history = $this->messages->findRecent($this->user());

        return $this->render('coach/index.html.twig', [
            'suggestions' => self::SUGGESTIONS,
            'tone' => $this->profiles->getOrCreate($this->user())->getCoachTone(),
            'aiConfigured' => $this->credentials->aiFor($this->user()) !== null,
            'history' => array_map(static fn (CoachMessage $message) => ['role' => $message->getRole(), 'content' => $message->getContent()], $history),
        ]);
    }

    /** Reçoit un message et renvoie la réponse au fil de l'eau (texte brut). */
    #[Route('/coach/message', name: 'app_coach_chat', methods: ['POST'])]
    public function chat(Request $request): Response
    {
        $this->requireCsrf($request);
        $body = json_decode($request->getContent(), true);
        $question = $this->cleanMessage(is_array($body) ? ($body['message'] ?? null) : null);
        if ($question === null) {
            return new JsonResponse(['error' => 'Message invalide.'], 422);
        }

        $messages = array_map(static fn (CoachMessage $message) => ['role' => $message->getRole(), 'content' => $message->getContent()], $this->messages->findRecent($this->user(), self::MAX_MESSAGES));
        $messages[] = ['role' => 'user', 'content' => $question];

        return $this->streamAnswer($messages, $question);
    }

    #[Route('/coach/historique/effacer', name: 'app_coach_history_clear', methods: ['POST'])]
    public function clearHistory(Request $request): Response
    {
        $this->requireCsrf($request);
        $this->messages->deleteForUser($this->user());
        $this->addFlash('success', 'Historique du coach effacé.');

        return $this->redirectToRoute('app_coach');
    }

    #[Route('/coach/conseil-du-jour', name: 'app_coach_daily', methods: ['POST'])]
    public function daily(Request $request): Response
    {
        $this->requireCsrf($request);

        return $this->streamAnswer([[
            'role' => 'user',
            'content' => 'Donne-moi mon conseil du jour : en 4 phrases maximum, dis-moi comment je vais d\'après mes données et ce que je devrais faire aujourd\'hui (sport, récupération ou nutrition). Termine par une phrase d\'encouragement adaptée à mon ton.',
        ]]);
    }

    /** Conseils personnalisés sur les habitudes : l'IA croise les habitudes avec le sommeil, le sport, les repas et l'eau. */
    #[Route('/coach/conseil-habitudes', name: 'app_coach_habits', methods: ['POST'])]
    public function habits(Request $request): Response
    {
        $this->requireCsrf($request);

        return $this->streamAnswer([[
            'role' => 'user',
            'content' => 'Analyse mes habitudes du quotidien (section « Habitudes » du CONTEXTE) en les croisant avec mes autres données (sommeil, sport, repas, eau). En 12 lignes maximum : 1) ce qui va bien, avec un chiffre ou une série précise ; 2) trois habitudes à ajouter ou à ajuster, chacune avec POURQUOI (le lien avec mes données) et un EXEMPLE concret et facile à démarrer cette semaine. Esprit kaizen : de petits pas, jamais de régime extrême ni de diagnostic.',
        ]]);
    }

    /**
     * @param list<array{role: string, content: string}> $messages
     */
    private function streamAnswer(array $messages, ?string $question = null): Response
    {
        $user = $this->user();
        $config = $this->credentials->aiFor($user, 'coach');
        if ($config === null) {
            return new JsonResponse(['error' => 'Ajoutez votre clé API d\'IA dans Réglages → Connexions pour discuter avec le coach.'], 409);
        }
        if (!$this->aiLimiter->create((string) $user->getId())->consume()->isAccepted()) {
            return new JsonResponse(['error' => 'Limite de requêtes IA atteinte. Réessayez un peu plus tard.'], 429);
        }

        $tone = $this->profiles->getOrCreate($user)->getCoachTone();
        // Bloc 1 : règles stables (mises en cache côté Anthropic). Bloc 2 : données du jour.
        $system = [
            ['type' => 'text', 'text' => CoachPrompts::coachRules($tone), 'cache_control' => ['type' => 'ephemeral']],
            ['type' => 'text', 'text' => $this->context->build($user)],
        ];

        try {
            $stream = $this->ai->stream($config, $system, $messages);
            // On lit le premier morceau AVANT de répondre : les erreurs (clé invalide…) deviennent un vrai code HTTP.
            $first = $stream->current();
        } catch (AiException $e) {
            return new JsonResponse(['error' => $e->userMessage], 502);
        }

        $em = $this->em;
        $response = new StreamedResponse(function () use ($stream, $first, $em, $question, $user): void {
            $answer = '';
            if ($first !== null) {
                echo $first;
                $answer .= $first;
                @ob_flush();
                flush();
            }
            try {
                $stream->next();
                while ($stream->valid()) {
                    echo $stream->current();
                    $answer .= $stream->current();
                    @ob_flush();
                    flush();
                    $stream->next();
                }
            } catch (AiException $e) {
                echo "\n\nErreur : ".$e->userMessage;

                return;
            }
            if ($question !== null && trim($answer) !== '') {
                $em->persist(new CoachMessage($user, 'user', $question));
                $em->persist(new CoachMessage($user, 'assistant', $answer));
                $em->flush();
            }
        });
        $response->headers->set('Content-Type', 'text/plain; charset=UTF-8');
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('X-Accel-Buffering', 'no'); // empêche Nginx de bufferiser le flux

        return $response;
    }

    /** Valide le message reçu du navigateur. */
    private function cleanMessage(mixed $raw): ?string
    {
        if (!is_string($raw)) {
            return null;
        }
        $text = trim($raw);

        return $text === '' ? null : mb_substr($text, 0, self::MAX_CHARS);
    }
}
