<?php

namespace App\Controller;

use App\Entity\Profile;
use App\Entity\User;
use App\Enum\CoachTone;
use App\Enum\Goal;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

/** Création de compte, avec consentements explicites (RGPD) conservés comme preuve. */
final class RegistrationController extends AbstractAppController
{
    public function __construct(
        #[Autowire('%env(bool:REGISTRATION_OPEN)%')] private readonly bool $registrationOpen,
    ) {
    }

    #[Route('/inscription', name: 'app_register', methods: ['GET', 'POST'])]
    public function register(
        Request $request,
        UserRepository $users,
        EntityManagerInterface $em,
        UserPasswordHasherInterface $hasher,
        Security $security,
        RateLimiterFactoryInterface $registrationLimiter,
    ): Response {
        if ($this->getUser() !== null) {
            return $this->redirectToRoute('app_today');
        }
        if (!$this->registrationOpen) {
            return $this->render('security/register_closed.html.twig');
        }

        $errors = [];
        $email = '';
        $firstName = '';
        $weight = '';
        $sleepTargetHours = '8';
        $goal = Goal::Maintain;
        $tone = CoachTone::Motivating;
        $targetEvent = '';
        $dailyReportEnabled = false;
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('register', $request->request->getString('_token'))) {
                $errors[] = 'Session expirée : recharge la page et réessaie.';
            } elseif (!$registrationLimiter->create((string) $request->getClientIp())->consume()->isAccepted()) {
                $errors[] = 'Trop de créations de compte depuis votre connexion. Réessayez dans une heure.';
            } else {
                $r = $request->request;
                $firstName = trim($r->getString('first_name'));
                $email = mb_strtolower(trim($r->getString('email')));
                $password = $r->getString('password');
                $weight = trim(str_replace(',', '.', $r->getString('weight')));
                $sleepTargetHours = trim(str_replace(',', '.', $r->getString('sleep_target_hours', '8')));
                $goal = Goal::tryFrom($r->getString('goal')) ?? Goal::Maintain;
                $tone = CoachTone::tryFrom($r->getString('tone')) ?? CoachTone::Motivating;
                $targetEvent = mb_substr($r->getString('target_event'), 0, 255);
                $dailyReportEnabled = $r->getBoolean('daily_report');

                if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 180) {
                    $errors[] = 'Adresse e-mail invalide.';
                }
                if (mb_strlen($password) < 12) {
                    $errors[] = 'Le mot de passe doit contenir au moins 12 caractères (une phrase facile à retenir fait très bien l\'affaire).';
                }
                if ($password !== $r->getString('password_confirm')) {
                    $errors[] = 'Les deux mots de passe ne correspondent pas.';
                }
                if ($weight !== '' && ((float) $weight < 30 || (float) $weight > 250)) {
                    $errors[] = 'Le poids doit être compris entre 30 et 250 kg.';
                }
                if (!is_numeric($sleepTargetHours) || (float) $sleepTargetHours < 4 || (float) $sleepTargetHours > 12) {
                    $errors[] = 'L\'objectif de sommeil doit être compris entre 4 et 12 heures.';
                }
                // Consentements : NON pré-cochés, séparés, et obligatoires pour utiliser le service.
                if (!$r->getBoolean('accept_terms')) {
                    $errors[] = 'Vous devez accepter les conditions d\'utilisation et la politique de confidentialité.';
                }
                if (!$r->getBoolean('accept_health')) {
                    $errors[] = 'Le consentement au traitement de vos données de santé est nécessaire pour utiliser Balise.';
                }
                if ($errors === [] && $users->findOneBy(['email' => $email]) !== null) {
                    // Message volontairement neutre : on ne confirme pas si un e-mail est déjà inscrit.
                    $errors[] = 'Impossible de créer ce compte. Si vous êtes déjà inscrit·e, connectez-vous.';
                }
            }

            if ($errors === []) {
                $user = (new User())->setEmail($email)->setFirstName($firstName)->recordConsents();
                $user->setPassword($hasher->hashPassword($user, $password));
                $profile = (new Profile($user))
                    ->setWeightKg($weight === '' ? null : (float) $weight)
                    ->setSleepTargetHours((float) $sleepTargetHours)
                    ->setGoal($goal)
                    ->setCoachTone($tone)
                    ->setTargetEvent($targetEvent)
                    ->setDailyReportEnabled($dailyReportEnabled);
                $em->persist($user);
                $em->persist($profile);
                $em->flush();

                $security->login($user, 'form_login', 'main');
                $this->addFlash('success', 'Bienvenue ! Vous pourrez connecter votre montre et votre IA quand vous voudrez depuis le tutoriel.');

                return $this->redirectToRoute('app_today');
            }
        }

        return $this->render('security/register.html.twig', [
            'errors' => $errors,
            'email' => $email,
            'firstName' => $firstName,
            'weight' => $weight,
            'sleepTargetHours' => $sleepTargetHours,
            'goal' => $goal,
            'goals' => Goal::cases(),
            'tone' => $tone,
            'tones' => CoachTone::cases(),
            'targetEvent' => $targetEvent,
            'dailyReportEnabled' => $dailyReportEnabled,
        ], new Response('', $errors ? 422 : 200));
    }
}
