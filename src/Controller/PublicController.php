<?php

namespace App\Controller;

use App\Chart\ChartBuilder;
use App\Coach\AiProvider;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Pages publiques : accueil, tutoriel, pages légales (accessibles sans connexion). */
final class PublicController extends AbstractController
{
    public function __construct(
        #[Autowire('%env(LEGAL_NAME)%')] private readonly string $legalName,
        #[Autowire('%env(LEGAL_EMAIL)%')] private readonly string $legalEmail,
        #[Autowire('%env(LEGAL_ADDRESS)%')] private readonly string $legalAddress,
        #[Autowire('%env(LEGAL_HOST_NAME)%')] private readonly string $legalHostName,
        #[Autowire('%env(LEGAL_HOST_ADDRESS)%')] private readonly string $legalHostAddress,
        #[Autowire('%env(bool:REGISTRATION_OPEN)%')] private readonly bool $registrationOpen,
    ) {
    }

    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function home(ChartBuilder $charts): Response
    {
        if ($this->getUser() !== null) {
            return $this->redirectToRoute('app_today');
        }

        // Aperçu de la section « Récupération » : un graphique réel du produit, alimenté par des valeurs d'EXEMPLE (annoncé comme tel dans la page).
        $sample = [7.4, 6.9, 7.8, 8.1, 6.2, 7.0, 7.6, 8.3, 7.2, 6.8, 7.9, 7.5, 5.9, 7.1, 7.7, 8.0, 7.4, 6.6, 7.3, 7.8, 8.2, 7.0, 7.5, 6.7, 7.4, 7.9, 7.6, 8.1];
        $labels = [];
        for ($i = 27; $i >= 0; --$i) {
            $labels[] = (new \DateTimeImmutable("-$i days"))->format('d/m');
        }

        return $this->render('public/home.html.twig', [
            'registrationOpen' => $this->registrationOpen,
            'sleepCharts' => $charts->sized(fn (int $w, int $h) => $charts->bars($sample, $labels, 8.0, 6.5, ' h', $w, $h), 1100, 260),
        ] + $this->legal());
    }

    /** Tutoriel complet : la vidéo y est aussi (et sur l'accueil, avec un lien vers cette page). */
    #[Route('/tuto', name: 'app_tuto', methods: ['GET'])]
    public function tutorial(): Response
    {
        return $this->render('public/tuto.html.twig', ['registrationOpen' => $this->registrationOpen, 'providers' => AiProvider::cases()] + $this->legal());
    }

    #[Route('/confidentialite', name: 'app_privacy', methods: ['GET'])]
    public function privacy(): Response
    {
        return $this->render('public/privacy.html.twig', $this->legal());
    }

    #[Route('/cgu', name: 'app_terms', methods: ['GET'])]
    public function terms(): Response
    {
        return $this->render('public/terms.html.twig', $this->legal());
    }

    #[Route('/mentions-legales', name: 'app_legal', methods: ['GET'])]
    public function legalNotice(): Response
    {
        return $this->render('public/legal.html.twig', $this->legal());
    }

    /** @return array<string, mixed> */
    private function legal(): array
    {
        return [
            'legal' => ['name' => $this->legalName, 'email' => $this->legalEmail, 'address' => $this->legalAddress,
                'host_name' => $this->legalHostName, 'host_address' => $this->legalHostAddress,
                // Tant que ces valeurs sont les valeurs par défaut, on affiche un avertissement sur les pages légales.
                'incomplete' => $this->legalName === 'À renseigner' || $this->legalEmail === 'contact@example.com' || $this->legalHostName === 'À renseigner' || $this->legalHostAddress === 'À renseigner'],
        ];
    }
}
