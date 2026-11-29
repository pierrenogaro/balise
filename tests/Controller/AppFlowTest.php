<?php

namespace App\Tests\Controller;

use App\Entity\User;
use App\Repository\ProfileRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Tests « de bout en bout » : on simule un navigateur qui parle à l'app.
 * Ils vérifient surtout la SÉCURITÉ et le RGPD : accès protégé, consentements, export, suppression.
 */
final class AppFlowTest extends WebTestCase
{
    private const PASSWORD = 'correct horse battery staple';
    private KernelBrowser $client;
    /** @var list<string> */
    private array $createdEmails = [];

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    protected function tearDown(): void
    {
        // Ménage : on supprime les comptes de test (les données liées partent en cascade).
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        foreach ($this->createdEmails as $email) {
            $user = static::getContainer()->get(UserRepository::class)->findOneBy(['email' => $email]);
            if ($user) {
                $em->remove($user);
            }
        }
        $em->flush();
        parent::tearDown();
    }

    private function createUser(): User
    {
        $email = 'test-'.bin2hex(random_bytes(4)).'@example.test';
        $this->createdEmails[] = $email;
        $user = (new User())->setEmail($email)->recordConsents();
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, self::PASSWORD));
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist($user);
        $em->flush();

        return $user;
    }

    /** @dataProvider */
    public static function privatePages(): iterable
    {
        foreach (['/app', '/recup', '/sport', '/sport/muscu', '/nutrition', '/coach', '/reglages', '/reglages/export', '/historique', '/recup/historique', '/sport/historique', '/nutrition/historique'] as $url) {
            yield $url => [$url];
        }
    }

    /** @dataProvider privatePages */
    #[\PHPUnit\Framework\Attributes\DataProvider('privatePages')]
    public function testPrivatePagesRequireLogin(string $url): void
    {
        $this->client->request('GET', $url);
        self::assertResponseRedirects('/login');
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('publicPages')]
    public function testPublicPagesAreOpen(string $url): void
    {
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
    }

    public static function publicPages(): iterable
    {
        foreach (['/', '/tuto', '/login', '/inscription', '/confidentialite', '/cgu', '/mentions-legales'] as $url) {
            yield $url => [$url];
        }
    }

    /** L'accueil garde la vidéo tutoriel ET renvoie vers la page tutoriel complète, qui contient aussi la vidéo. */
    public function testHomeKeepsTutorialVideoAndLinksToTutorialPage(): void
    {
        $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#tutoriel [data-tutovideo-src-value="/videos/tuto-connexion-montre.mp4"]');
        self::assertSelectorExists('#tutoriel a[href="/tuto"]');
        self::assertSelectorTextContains('h1', 'Chaque jour, un pas de plus.');

        $this->client->request('GET', '/tuto');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-tutovideo-src-value="/videos/tuto-connexion-montre.mp4"]');
        self::assertSelectorTextContains('body', 'Étape 4 · Connectez votre coach');
        self::assertSelectorTextContains('body', 'Télécharger les données de santé');
    }

    public function testPostRoutesRefuseMissingCsrfToken(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);
        $this->client->request('POST', '/reglages/effacer-donnees');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', '/sync');
        self::assertResponseStatusCodeSame(403);
    }

    public function testRegistrationNeedsBothConsents(): void
    {
        $email = 'reg-'.bin2hex(random_bytes(4)).'@example.test';
        $this->createdEmails[] = $email;

        $crawler = $this->client->request('GET', '/inscription');
        $form = $crawler->selectButton('Créer mon compte')->form(['email' => $email, 'password' => self::PASSWORD, 'password_confirm' => self::PASSWORD]);
        $this->client->submit($form); // aucune case cochée
        self::assertResponseStatusCodeSame(422);
        self::assertNull(static::getContainer()->get(UserRepository::class)->findOneBy(['email' => $email]));
    }

    public function testRegistrationRecordsConsentsAndLogsIn(): void
    {
        $email = 'reg-'.bin2hex(random_bytes(4)).'@example.test';
        $this->createdEmails[] = $email;

        $crawler = $this->client->request('GET', '/inscription');
        $form = $crawler->selectButton('Créer mon compte')->form(['email' => $email, 'password' => self::PASSWORD, 'password_confirm' => self::PASSWORD]);
        $form['accept_terms']->tick();
        $form['accept_health']->tick();
        $this->client->submit($form);
        // Après l'inscription, on arrive sur « Aujourd'hui » (/app), qui propose de connecter Intervals.icu.
        self::assertResponseRedirects('/app');

        $user = static::getContainer()->get(UserRepository::class)->findOneBy(['email' => $email]);
        self::assertNotNull($user);
        self::assertNotNull($user->getHealthConsentAt(), 'La date du consentement santé doit être conservée comme preuve.');
        self::assertNotSame(self::PASSWORD, $user->getPassword(), 'Le mot de passe ne doit jamais être stocké en clair.');
    }

    public function testShortPasswordIsRefused(): void
    {
        $crawler = $this->client->request('GET', '/inscription');
        $form = $crawler->selectButton('Créer mon compte')->form(['email' => 'short@example.test', 'password' => 'short', 'password_confirm' => 'short']);
        $form['accept_terms']->tick();
        $form['accept_health']->tick();
        $this->client->submit($form);
        self::assertResponseStatusCodeSame(422);
    }

    public function testApiKeysAreStoredEncryptedAndNeverShown(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/reglages');
        $form = $crawler->filter('form[action="/reglages/connexions"]')->form([
            'intervals_athlete_id' => '123456',
            'intervals_api_key' => 'intervalsSecretKey123',
            'ai_provider' => 'anthropic',
            'ai_api_key' => 'sk-ant-api03-thisIsASecretClaudeKey',
        ]);
        $this->client->submit($form);
        self::assertResponseRedirects('/reglages');

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $profile = static::getContainer()->get(ProfileRepository::class)->findOneBy(['user' => $user->getId()]);
        self::assertSame('i123456', $profile->getIntervalsAthleteId());
        self::assertStringNotContainsString('intervalsSecretKey123', (string) $profile->getIntervalsApiKeyEnc());
        self::assertStringNotContainsString('thisIsASecretClaudeKey', (string) $profile->getAiApiKeyEnc());

        $this->client->followRedirect();
        $html = $this->client->getResponse()->getContent();
        self::assertStringNotContainsString('intervalsSecretKey123', $html);
        self::assertStringNotContainsString('thisIsASecretClaudeKey', $html);
    }

    public function testExportContainsDataButNoSecrets(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);
        $crawler = $this->client->request('GET', '/reglages');
        $this->client->submit($crawler->filter('form[action="/reglages/connexions"]')->form(['ai_provider' => 'openai', 'ai_api_key' => 'sk-proj-exportSecretKeyValue']));

        $this->client->request('GET', '/reglages/export');
        self::assertResponseIsSuccessful();
        $json = $this->client->getResponse()->getContent();
        $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

        self::assertSame($user->getEmail(), $data['account']['email']);
        self::assertTrue($data['profile']['ai_api_key_saved']);
        self::assertSame('openai', $data['profile']['ai_provider']);
        self::assertStringNotContainsString('exportSecretKeyValue', $json);
        self::assertStringNotContainsString($user->getPassword(), $json);
    }

    public function testDeleteAccountNeedsPasswordAndConfirmation(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);
        $crawler = $this->client->request('GET', '/reglages');
        $form = $crawler->filter('form[action="/reglages/supprimer-compte"]')->form(['password' => 'wrong password', 'confirm' => 'SUPPRIMER']);
        $this->client->submit($form);
        self::assertNotNull(static::getContainer()->get(UserRepository::class)->findOneBy(['email' => $user->getEmail()]), 'Mauvais mot de passe : le compte doit rester.');

        $crawler = $this->client->request('GET', '/reglages');
        $form = $crawler->filter('form[action="/reglages/supprimer-compte"]')->form(['password' => self::PASSWORD, 'confirm' => 'oui']);
        $this->client->submit($form);
        self::assertNotNull(static::getContainer()->get(UserRepository::class)->findOneBy(['email' => $user->getEmail()]), 'Sans « SUPPRIMER », le compte doit rester.');
    }

    public function testDeleteAccountRemovesEverything(): void
    {
        $user = $this->createUser();
        $email = $user->getEmail();
        $this->client->loginUser($user);
        $this->client->request('GET', '/reglages'); // crée le profil
        $crawler = $this->client->request('GET', '/reglages');
        $form = $crawler->filter('form[action="/reglages/supprimer-compte"]')->form(['password' => self::PASSWORD, 'confirm' => 'SUPPRIMER']);
        $this->client->submit($form);
        self::assertResponseRedirects('/');

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        self::assertNull(static::getContainer()->get(UserRepository::class)->findOneBy(['email' => $email]));
        $count = (int) $em->getConnection()->fetchOne('SELECT COUNT(*) FROM profile p LEFT JOIN "user" u ON u.id = p.user_id WHERE u.id IS NULL');
        self::assertSame(0, $count, 'Aucun profil orphelin ne doit rester.');

        // La session est fermée : les pages privées redirigent de nouveau vers la connexion.
        $this->client->request('GET', '/app');
        self::assertResponseRedirects('/login');
    }

    public function testUsersCannotSeeEachOthersSets(): void
    {
        $alice = $this->createUser();
        $bob = $this->createUser();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $set = new \App\Entity\WorkoutSet($alice, new \DateTimeImmutable('today'), 'Squat', 5, 100);
        $em->persist($set);
        $em->flush();
        $setId = $set->getId();

        // Bob tente de supprimer la série d'Alice.
        $this->client->loginUser($bob);
        $crawler = $this->client->request('GET', '/sport/muscu');
        $token = $crawler->filter('input[name=_token]')->first()->attr('value');
        $this->client->request('POST', "/sport/muscu/serie/$setId/supprimer", ['_token' => $token]);

        $em->clear();
        self::assertNotNull($em->find(\App\Entity\WorkoutSet::class, $setId), 'La série d\'Alice ne doit pas avoir été supprimée par Bob.');
    }

    /** Revue de code #3 : l'e-mail est enregistré en minuscules, la connexion doit l'accepter en majuscules. */
    public function testLoginIsCaseInsensitive(): void
    {
        $user = $this->createUser();
        $crawler = $this->client->request('GET', '/login');
        $form = $crawler->selectButton('Se connecter')->form(['_username' => strtoupper($user->getEmail()), '_password' => self::PASSWORD]);
        $this->client->submit($form);
        self::assertResponseRedirects('/app');
    }

    /** Revue de code #6 : une macro « infinie » (1e999) ne doit jamais être enregistrée (elle casserait l'export). */
    public function testMealWithInfiniteMacroIsRefused(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);
        $crawler = $this->client->request('GET', '/nutrition');
        $token = $crawler->filter('input[name=_token]')->first()->attr('value');
        $this->client->request('POST', '/nutrition/repas', ['_token' => $token, 'name' => 'Test', 'kcal' => 500, 'protein' => '1e999', 'carbs' => 10, 'fat' => 10]);

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        self::assertCount(0, $em->getRepository(\App\Entity\Meal::class)->findBy(['user' => $user->getId()]));

        $this->client->request('GET', '/reglages/export'); // l'export doit rester possible
        self::assertResponseIsSuccessful();
    }

    /** Revue de code #1 : effacer les données déconnecte Intervals.icu, sinon la synchro les ramènerait. */
    public function testEraseHealthDataAlsoDisconnectsIntervals(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);
        $crawler = $this->client->request('GET', '/reglages');
        $this->client->submit($crawler->filter('form[action="/reglages/connexions"]')->form(['intervals_athlete_id' => '123456', 'intervals_api_key' => 'intervalsSecretKey123']));
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $fresh = $em->find(User::class, $user->getId()); // l'objet de départ est « détaché » après la requête
        $em->persist(new \App\Entity\WorkoutSet($fresh, new \DateTimeImmutable('today'), 'Squat', 5, 100));
        $em->flush();
        $creds = static::getContainer()->get(\App\Security\CredentialsProvider::class);
        self::assertNotNull($creds->intervalsFor($fresh));

        $crawler = $this->client->request('GET', '/reglages');
        $this->client->submit($crawler->filter('form[action="/reglages/effacer-donnees"]')->form());
        self::assertResponseRedirects('/reglages');

        $em->clear();
        $fresh = $em->find(User::class, $user->getId());
        self::assertNull($creds->intervalsFor($fresh), 'Intervals.icu doit être déconnecté après l\'effacement.');
        self::assertCount(0, $em->getRepository(\App\Entity\WorkoutSet::class)->findBy(['user' => $user->getId()]));
    }

    /** Changer de fournisseur d'IA sans saisir la clé du nouveau est refusé (l'ancienne clé ne marcherait pas). */
    public function testChangingAiProviderRequiresNewKey(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);
        $crawler = $this->client->request('GET', '/reglages');
        $this->client->submit($crawler->filter('form[action="/reglages/connexions"]')->form(['ai_provider' => 'anthropic', 'ai_api_key' => 'sk-ant-api03-firstKeyValueHere']));
        $crawler = $this->client->request('GET', '/reglages');
        $this->client->submit($crawler->filter('form[action="/reglages/connexions"]')->form(['ai_provider' => 'openai']));

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $profile = static::getContainer()->get(ProfileRepository::class)->findOneBy(['user' => $user->getId()]);
        self::assertSame('anthropic', $profile->getAiProvider()->value, 'Le fournisseur ne doit pas changer sans nouvelle clé.');
    }

    public function testInvalidAiKeyForProviderIsRefused(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);
        $crawler = $this->client->request('GET', '/reglages');
        // Une clé Anthropic doit commencer par « sk-ant- ».
        $this->client->submit($crawler->filter('form[action="/reglages/connexions"]')->form(['ai_provider' => 'anthropic', 'ai_api_key' => 'sk-proj-notAnAnthropicKey123']));
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $profile = static::getContainer()->get(ProfileRepository::class)->findOneBy(['user' => $user->getId()]);
        self::assertFalse($profile->hasAiKey());
    }

    /** Le journal liste chaque jour, y compris ceux sans donnée, avec « n/a » (jamais 0) pour les valeurs absentes. */
    public function testJournalShowsEachDayWithDetails(): void
    {
        $user = $this->createUser();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist((new \App\Entity\WellnessDay($user, new \DateTimeImmutable('-1 day')))->hydrate(['sleepSecs' => 7 * 3600, 'hrv' => 61]));
        $em->persist((new \App\Entity\Meal($user, 'Porridge', new \DateTimeImmutable('-1 day 08:00')))->setMacros(450, 15, 70, 10, null));
        $em->flush();

        $this->client->loginUser($user);
        $crawler = $this->client->request('GET', '/historique?jours=30');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', '1 jour avec des données sur 30');
        self::assertSelectorTextContains('body', 'Rien de synchronisé ce jour-là');
        self::assertSelectorTextContains('body', 'Porridge');
        self::assertSelectorTextContains('body', 'n/a'); // FC de repos absente : n/a, pas 0
        self::assertCount(1, $crawler->filter('details'));

        $this->client->request('GET', '/historique?jours=7'); // période inconnue : retombe sur 30 jours
        self::assertSelectorTextContains('body', 'sur 30');
    }

    public function testGenerateReportEndpointNeedsCsrfAndWorksWithoutAiKey(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);
        $this->client->request('POST', '/bilan');
        self::assertResponseStatusCodeSame(403);

        $crawler = $this->client->request('GET', '/reglages');
        $token = $crawler->filter('input[name=_token]')->first()->attr('value');
        $this->client->request('POST', '/bilan', ['_token' => $token, 'force' => '1']);
        self::assertResponseIsSuccessful();
        $data = json_decode($this->client->getResponse()->getContent(), true);
        self::assertSame('rules', $data['source']);
        self::assertStringContainsString('Forme', $data['text']);
    }

    public function testDailyReportIsOffByDefaultAndCanBeEnabled(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);
        $crawler = $this->client->request('GET', '/reglages');
        self::assertFalse(static::getContainer()->get(ProfileRepository::class)->getOrCreate($user)->isDailyReportEnabled());

        $form = $crawler->filter('form[action="/reglages/preferences"]')->form();
        $form['daily_report']->tick();
        $this->client->submit($form);
        self::assertResponseRedirects();

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        self::assertTrue(static::getContainer()->get(ProfileRepository::class)->findOneBy(['user' => $user->getId()])->isDailyReportEnabled());
    }

    public function testExportIncludesReportsAndEraseRemovesThem(): void
    {
        $user = $this->createUser();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist((new \App\Entity\DailyReport($user, new \DateTimeImmutable('today')))->update('- **Forme** : test', 'rules'));
        $em->flush();
        $this->client->loginUser($user);

        $this->client->request('GET', '/reglages/export');
        $data = json_decode($this->client->getResponse()->getContent(), true);
        self::assertCount(1, $data['daily_reports']);

        $crawler = $this->client->request('GET', '/reglages');
        $this->client->submit($crawler->filter('form[action="/reglages/effacer-donnees"]')->form());
        $em->clear();
        self::assertSame(0, (int) $em->getConnection()->fetchOne('SELECT COUNT(*) FROM daily_report WHERE user_id = ?', [$user->getId()]));
    }

    /** Bug corrigé : « 8,00 » (virgule) dans un champ numérique est rejeté par le navigateur, le champ s'affichait vide. */
    public function testSleepTargetFieldIsPrefilledWithAValueTheBrowserAccepts(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);

        $this->client->request('GET', '/reglages');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('input#sleep_target_hours[value="8"]');
    }

    /** Sans clé d'IA, la page Nutrition le dit tout de suite et bloque le bouton, au lieu d'échouer après le clic. */
    public function testNutritionExplainsMissingAiKeyUpFront(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);

        $this->client->request('GET', '/nutrition');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'a besoin de votre clé API d\'IA');
        self::assertSelectorExists('button[data-meal-target="analyzeButton"][disabled]');
    }

    /** Une séance de musculation : création, ajout de séries (virgule acceptée), routine, relance depuis la routine, suppression. */
    public function testStrengthSessionLifecycleWithRoutines(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $count = static fn (string $table): int => (int) $em->getConnection()->fetchOne("SELECT COUNT(*) FROM $table WHERE user_id = ?", [$user->getId()]);

        // 1. Créer une séance vide nommée.
        $crawler = $this->client->request('GET', '/sport/muscu');
        $this->client->submit($crawler->filter('form[action="/sport/muscu/seance"]')->first()->form(['name' => 'Haut du corps']));
        self::assertResponseRedirects();
        $location = (string) $this->client->getResponse()->headers->get('Location');
        self::assertMatchesRegularExpression('#^/sport/muscu/seance/\d+$#', $location);
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('h1', 'Haut du corps');

        // 2. Ajouter 3 séries avec une charge à virgule.
        $this->client->submit($crawler->filter('form[action$="/serie"]')->form(['exercise' => 'Développé couché', 'weight' => '82,5', 'reps' => '8', 'series' => '3']));
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('main', '8 × 82,5 kg');
        self::assertCount(3, $crawler->filter('form[action*="/serie/"]'), 'Une ligne supprimable par série.');
        self::assertSame(3, $count('workout_set'));

        // 3. Une série invalide est refusée avec un message, sans rien enregistrer.
        $this->client->submit($crawler->filter('form[action$="/serie"]')->form(['exercise' => '', 'weight' => '50', 'reps' => '8', 'series' => '1']));
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('main', 'Série invalide');
        self::assertSame(3, $count('workout_set'));

        // 4. Compléter les infos (durée, notes).
        $this->client->submit($crawler->filter('form[action$="/infos"]')->form(['duration' => '55', 'notes' => 'Bonne séance']));
        $this->client->followRedirect();
        self::assertSelectorTextContains('main', '55 min');
        self::assertSelectorTextContains('main', 'Bonne séance');

        // 5. Enregistrer comme routine.
        $crawler = $this->client->request('GET', $location);
        $this->client->submit($crawler->filter('form[action$="/routine"]')->form(['name' => 'Pecs']));
        $this->client->followRedirect();
        self::assertSelectorTextContains('main', 'Routine enregistrée');
        self::assertSame(1, $count('routine'));

        // 6. La routine apparaît sur la page Musculation ; la relancer crée une nouvelle séance avec 3 séries.
        $crawler = $this->client->request('GET', '/sport/muscu');
        self::assertSelectorTextContains('main', 'Pecs');
        self::assertSelectorTextContains('main', 'Développé couché 3×8');
        $this->client->submit($crawler->filter('form[action="/sport/muscu/seance"]')->last()->form());
        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertSelectorTextContains('h1', 'Pecs', 'Une séance lancée depuis une routine en reprend le nom.');
        self::assertSame(2, $count('workout_session'));
        self::assertSame(6, $count('workout_set'));

        // 7. Supprimer la première séance supprime aussi ses séries (mais pas celles de l'autre séance).
        $crawler = $this->client->request('GET', $location);
        $this->client->submit($crawler->filter('form[action="'.$location.'/supprimer"]')->form());
        self::assertResponseRedirects('/sport/muscu');
        self::assertSame(1, $count('workout_session'));
        self::assertSame(3, $count('workout_set'));
    }

    /** Les séances sont privées : un autre utilisateur obtient une 404, et rien n'est supprimé. */
    public function testStrengthSessionsArePrivate(): void
    {
        $alice = $this->createUser();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $session = new \App\Entity\WorkoutSession($alice, new \DateTimeImmutable('today'), 'Séance secrète');
        $em->persist($session);
        $em->persist((new \App\Entity\WorkoutSet($alice, new \DateTimeImmutable('today'), 'Squat', 5, 100.0))->inSession($session));
        $em->flush();
        $sessionId = $session->getId();

        $this->client->loginUser($this->createUser());
        $this->client->request('GET', '/sport/muscu/seance/'.$sessionId);
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/sport/muscu');
        self::assertSelectorTextNotContains('main', 'Séance secrète');
        self::assertSame(1, (int) $em->getConnection()->fetchOne('SELECT COUNT(*) FROM workout_session WHERE id = ?', [$sessionId]));
    }

    /** Export RGPD et effacement couvrent aussi les séances et les routines. */
    public function testExportAndEraseCoverSessionsAndRoutines(): void
    {
        $user = $this->createUser();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $session = new \App\Entity\WorkoutSession($user, new \DateTimeImmutable('today'), 'Jambes');
        $em->persist($session);
        $em->persist((new \App\Entity\WorkoutSet($user, new \DateTimeImmutable('today'), 'Squat', 5, 100.0))->inSession($session));
        $em->persist(new \App\Entity\Routine($user, 'Jambes', [['exercise' => 'Squat', 'sets' => 3, 'reps' => 5, 'weightKg' => 100.0]]));
        $em->flush();
        $this->client->loginUser($user);

        $this->client->request('GET', '/reglages/export');
        $data = json_decode($this->client->getResponse()->getContent(), true);
        self::assertSame('Jambes', $data['strength_sessions'][0]['name']);
        self::assertSame('Jambes', $data['strength_sets'][0]['session']);
        self::assertSame('Squat', $data['routines'][0]['exercises'][0]['exercise']);

        $crawler = $this->client->request('GET', '/reglages');
        $this->client->submit($crawler->filter('form[action="/reglages/effacer-donnees"]')->form());
        $em->clear();
        foreach (['workout_session', 'workout_set', 'routine'] as $table) {
            self::assertSame(0, (int) $em->getConnection()->fetchOne("SELECT COUNT(*) FROM $table WHERE user_id = ?", [$user->getId()]), $table);
        }
    }

    /** Le coach voit le poids (avec sa source) et les séances de musculation. */
    public function testCoachContextIncludesCurrentWeightAndSessions(): void
    {
        $user = $this->createUser();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist((new \App\Entity\WellnessDay($user, new \DateTimeImmutable('-1 day')))->hydrate(['weight' => 71.9]));
        $session = new \App\Entity\WorkoutSession($user, new \DateTimeImmutable('-1 day'), 'Haut du corps');
        $em->persist($session);
        $em->persist((new \App\Entity\WorkoutSet($user, new \DateTimeImmutable('-1 day'), 'Tractions', 8, 0.0))->inSession($session));
        $em->flush();

        $context = static::getContainer()->get(\App\Coach\CoachContextBuilder::class)->build($user);

        self::assertStringContainsString('Poids actuel : 71.9 kg (mesuré par la montre le', $context);
        self::assertStringContainsString('Haut du corps (1 série(s) : Tractions)', $context);
    }

    /** Réglages : le poids utilisé est expliqué, et « 0 / 28 jours » pour le poids n'est plus présenté comme un problème. */
    public function testSettingsExplainWhichWeightIsUsedAndWhyWatchWeightMayBeMissing(): void
    {
        $user = $this->createUser();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        static::getContainer()->get(ProfileRepository::class)->getOrCreate($user)->setWeightKg(72.0)->setIntervalsAthleteId('i1')->setIntervalsApiKeyEnc('x');
        $em->flush();
        $this->client->loginUser($user);

        $this->client->request('GET', '/reglages');

        self::assertSelectorTextContains('#profil', 'Poids utilisé par Balise : 72,0 kg');
        self::assertSelectorTextContains('#profil', 'celui de votre profil');
        self::assertSelectorTextContains('#connexions', 'non envoyé par la montre');
        self::assertSelectorTextContains('#connexions', 'Normal : la plupart des montres n\'envoient pas le poids');
    }

    /** Un repas peut être enregistré à un autre jour et à une autre heure ; jamais dans le futur ni trop loin dans le passé. */
    public function testMealIsSavedWithTheChosenDayAndTime(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $eatenAts = static fn (): array => $em->getConnection()->fetchFirstColumn('SELECT eaten_at FROM meal WHERE user_id = ? ORDER BY id', [$user->getId()]);
        $submit = function (array $values): void {
            $crawler = $this->client->request('GET', '/nutrition');
            $form = $crawler->filter('form[action="/nutrition/repas"]')->form(array_merge(['name' => 'Pâtes', 'kcal' => '600', 'protein' => '20', 'carbs' => '90', 'fat' => '10', 'advice' => ''], $values));
            $this->client->submit($form);
        };

        $yesterday = (new \DateTimeImmutable('yesterday'))->format('Y-m-d');
        $submit(['eaten_on' => $yesterday, 'eaten_time' => '13:05']);
        self::assertSame($yesterday.' 13:05:00', $eatenAts()[0], 'Le jour et l\'heure choisis sont respectés.');

        $submit(['eaten_on' => (new \DateTimeImmutable('today'))->format('Y-m-d'), 'eaten_time' => '23:59']);
        self::assertLessThanOrEqual(new \DateTimeImmutable('+1 minute'), new \DateTimeImmutable($eatenAts()[1]), 'Un repas ne peut pas être dans le futur.');

        $submit(['eaten_on' => (new \DateTimeImmutable('-60 days'))->format('Y-m-d'), 'eaten_time' => '10:00']);
        self::assertSame((new \DateTimeImmutable('today'))->format('Y-m-d'), (new \DateTimeImmutable($eatenAts()[2]))->format('Y-m-d'), 'Au-delà de 30 jours : on retombe sur aujourd\'hui.');
    }

    /** On peut corriger l'heure d'un repas ; une heure invalide est refusée ; le repas d'un autre est intouchable. */
    public function testMealTimeCanBeChangedButNotByAnotherUser(): void
    {
        $alice = $this->createUser();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $meal = (new \App\Entity\Meal($alice, 'Déjeuner', new \DateTimeImmutable('today 00:30')))->setMacros(600, 20.0, 80.0, 15.0, null);
        $em->persist($meal);
        $em->flush();
        $mealId = $meal->getId();
        $eatenAt = static fn (): string => (new \DateTimeImmutable((string) $em->getConnection()->fetchOne('SELECT eaten_at FROM meal WHERE id = ?', [$mealId])))->format('H:i');

        $this->client->loginUser($alice);
        $crawler = $this->client->request('GET', '/nutrition');
        $this->client->submit($crawler->filter('form[action="/nutrition/repas/'.$mealId.'/heure"]')->form(['time' => '00:01']));
        self::assertSame('00:01', $eatenAt());

        $crawler = $this->client->request('GET', '/nutrition');
        $this->client->submit($crawler->filter('form[action="/nutrition/repas/'.$mealId.'/heure"]')->form(['time' => 'abc']));
        $this->client->followRedirect();
        self::assertSelectorTextContains('main', 'Heure invalide');
        self::assertSame('00:01', $eatenAt());

        // Bob, avec un jeton valide pour LUI, ne peut pas modifier le repas d'Alice.
        $this->client->loginUser($this->createUser());
        $crawler = $this->client->request('GET', '/nutrition');
        $token = $crawler->filter('input[name="_token"]')->first()->attr('value');
        $this->client->request('POST', '/nutrition/repas/'.$mealId.'/heure', ['_token' => $token, 'time' => '00:02']);
        self::assertSame('00:01', $eatenAt());
    }

    /** La page Nutrition montre mangé, brûlé en séances, dépense estimée (base + séances) et écart. */
    public function testNutritionShowsTheEnergyBalance(): void
    {
        $user = $this->createUser();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        static::getContainer()->get(ProfileRepository::class)->getOrCreate($user)->setWeightKg(70.0);
        $em->persist((new \App\Entity\Activity($user, 'e1', new \DateTimeImmutable('today 00:10')))->hydrate(['type' => 'Run', 'moving_time' => 1800, 'calories' => 500]));
        $em->persist((new \App\Entity\Meal($user, 'Déjeuner', new \DateTimeImmutable('today 00:20')))->setMacros(600, 20.0, 80.0, 15.0, null));
        $em->flush();
        $this->client->loginUser($user);

        $this->client->request('GET', '/nutrition');

        self::assertResponseIsSuccessful();
        // Base 70 × 24 × 1,35 = 2268 ; + 500 de séance = 2768 ; écart = 600 − 2768 = −2168.
        self::assertSelectorTextContains('[aria-label="Bilan d\'énergie du jour"]', '2 768');
        self::assertSelectorTextContains('[aria-label="Bilan d\'énergie du jour"]', '-2 168');
        self::assertSelectorTextContains('[aria-label="Bilan d\'énergie du jour"]', 'Brûlé en séances');
    }

    /** Sport : calories brûlées sur 7 jours (valeurs de la montre) dans Outdoor, l'historique du sport et l'Historique total. */
    public function testBurnedCaloriesAreShownInSportAndHistories(): void
    {
        $user = $this->createUser();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist((new \App\Entity\Activity($user, 'k1', new \DateTimeImmutable('-1 day 08:00')))->hydrate(['type' => 'TrailRun', 'moving_time' => 3600, 'calories' => 400]));
        $em->persist((new \App\Entity\Activity($user, 'k2', new \DateTimeImmutable('-2 days 08:00')))->hydrate(['type' => 'Ride', 'moving_time' => 3600, 'calories' => 250]));
        $em->persist((new \App\Entity\Activity($user, 'k3', new \DateTimeImmutable('-3 days 08:00')))->hydrate(['type' => 'Hike', 'moving_time' => 3600])); // aucune calorie transmise
        $em->flush();
        $this->client->loginUser($user);

        $this->client->request('GET', '/sport');
        self::assertSelectorTextContains('main', 'Calories brûlées');
        self::assertSelectorTextContains('main', '650');

        $this->client->request('GET', '/sport/historique');
        self::assertSelectorTextContains('main', 'Calories brûlées');
        self::assertSelectorTextContains('main', '650');
        self::assertSelectorExists('#h-burned');

        $this->client->request('GET', '/historique');
        self::assertSelectorExists('#h-burned');
        self::assertSelectorTextContains('main', '400 kcal brûlées');
        self::assertSelectorTextContains('main', '250 kcal brûlées');
    }

    /** Eau : ajout rapide, quantité libre, quantité invalide refusée, annulation d'une erreur, et depuis l'écran Aujourd'hui. */
    public function testWaterCanBeAddedCustomizedAndUndone(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $total = static fn (): int => (int) $em->getConnection()->fetchOne('SELECT COALESCE(SUM(amount_ml), 0) FROM water_log WHERE user_id = ?', [$user->getId()]);

        // Bouton rapide (le premier : un verre de 250 ml).
        $crawler = $this->client->request('GET', '/nutrition');
        $this->client->submit($crawler->filter('form[action="/eau"]')->first()->form());
        self::assertResponseRedirects('/nutrition');
        self::assertSame(250, $total());

        // Quantité libre (le dernier formulaire : champ « Autre quantité »).
        $crawler = $this->client->request('GET', '/nutrition');
        $this->client->submit($crawler->filter('form[action="/eau"]')->last()->form(['amount' => '330']));
        self::assertSame(580, $total());

        // Quantité absurde : refusée avec un message, rien n'est enregistré.
        $crawler = $this->client->request('GET', '/nutrition');
        $this->client->submit($crawler->filter('form[action="/eau"]')->last()->form(['amount' => '5000']));
        $this->client->followRedirect();
        self::assertSelectorTextContains('main', 'Quantité invalide');
        self::assertSame(580, $total());

        // Annuler une erreur : la première prise (250 ml) est supprimée.
        $crawler = $this->client->request('GET', '/nutrition');
        self::assertSelectorTextContains('main', '0,58');
        $this->client->submit($crawler->filter('form[action^="/eau/"]')->first()->form());
        self::assertSame(330, $total());

        // Depuis l'écran Aujourd'hui, on revient sur Aujourd'hui.
        $crawler = $this->client->request('GET', '/app');
        $this->client->submit($crawler->filter('form[action="/eau"]')->first()->form());
        self::assertResponseRedirects('/app');
        self::assertSame(580, $total());
    }

    /** On ne peut pas annuler la prise d'eau d'un autre utilisateur. */
    public function testWaterEntriesArePrivate(): void
    {
        $alice = $this->createUser();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $log = new \App\Entity\WaterLog($alice, 500);
        $em->persist($log);
        $em->flush();
        $logId = $log->getId();

        $this->client->loginUser($this->createUser());
        $crawler = $this->client->request('GET', '/nutrition');
        $token = $crawler->filter('input[name="_token"]')->first()->attr('value');
        $this->client->request('POST', '/eau/'.$logId.'/supprimer', ['_token' => $token]);

        self::assertSame(1, (int) $em->getConnection()->fetchOne('SELECT COUNT(*) FROM water_log WHERE id = ?', [$logId]));
    }

    /** L'objectif d'eau se règle dans le profil : un nombre raisonnable, ou vide pour le calcul automatique. */
    public function testWaterGoalCanBeSetInTheProfile(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);
        $profile = static fn (): ?int => static::getContainer()->get(ProfileRepository::class)->getOrCreate($user)->getWaterGoalMl();
        $save = function (string $goal): void {
            $crawler = $this->client->request('GET', '/reglages');
            $this->client->submit($crawler->filter('form[action="/reglages"]')->first()->form(['water_goal_ml' => $goal]));
            $this->client->followRedirect();
        };
        static::getContainer()->get(EntityManagerInterface::class)->clear();

        $save('2800');
        static::getContainer()->get(EntityManagerInterface::class)->clear();
        self::assertSame(2800, $profile());

        $save('100'); // trop bas : refusé, l'ancienne valeur est conservée
        self::assertSelectorTextContains('main', 'entre 500 et 6');
        static::getContainer()->get(EntityManagerInterface::class)->clear();
        self::assertSame(2800, $profile());

        $save(''); // vide : retour au calcul automatique
        static::getContainer()->get(EntityManagerInterface::class)->clear();
        self::assertNull($profile());
    }

    /** Habitudes : ajout depuis le catalogue (avec pourquoi + exemple), doublon refusé, habitude perso, cocher/décocher, jours passés, retrait. */
    public function testHabitsLifecycle(): void
    {
        $user = $this->createUser();
        $this->client->loginUser($user);
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $habits = static fn (): int => (int) $em->getConnection()->fetchOne('SELECT COUNT(*) FROM habit WHERE user_id = ?', [$user->getId()]);
        $logs = static fn (): int => (int) $em->getConnection()->fetchOne('SELECT COUNT(*) FROM habit_log l JOIN habit h ON h.id = l.habit_id WHERE h.user_id = ?', [$user->getId()]);
        $token = fn (\Symfony\Component\DomCrawler\Crawler $c): string => (string) $c->filter('input[name="_token"]')->first()->attr('value');

        // La page propose des suggestions avec « Pourquoi » et « Exemple ».
        $crawler = $this->client->request('GET', '/habitudes');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Pourquoi :');
        self::assertSelectorTextContains('main', 'Exemple :');

        // Ajouter la première suggestion du catalogue.
        $this->client->submit($crawler->selectButton('Ajouter à mes habitudes')->first()->form());
        $crawler = $this->client->followRedirect();
        self::assertSame(1, $habits());
        self::assertSelectorTextContains('main', 'Se coucher avant 23 h');

        // Le même habitude du catalogue ne peut pas être ajoutée deux fois.
        $this->client->request('POST', '/habitudes', ['_token' => $token($crawler), 'key' => 'bed_early']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('main', 'déjà dans votre liste');
        self::assertSame(1, $habits());

        // Habitude perso.
        $crawler = $this->client->request('GET', '/habitudes');
        $this->client->submit($crawler->selectButton('Ajouter')->last()->form(['name' => 'Lire 10 pages']));
        self::assertSame(2, $habits());

        // Cocher aujourd'hui (le premier gros bouton) : « Fait aujourd'hui » et une série d'un jour.
        $crawler = $this->client->request('GET', '/habitudes');
        $this->client->submit($crawler->filter('form[action$="/jour"]')->first()->form());
        self::assertSame(1, $logs());
        $this->client->request('GET', '/habitudes');
        self::assertSelectorTextContains('main', 'Fait aujourd\'hui');
        self::assertSelectorTextContains('main', 'Série : 1 jour');

        // Décocher : on retire la ligne du jour.
        $crawler = $this->client->request('GET', '/habitudes');
        $this->client->submit($crawler->filter('form[action$="/jour"]')->first()->form());
        self::assertSame(0, $logs());

        // Corriger un jour oublié : la pastille d'il y a 3 jours.
        $crawler = $this->client->request('GET', '/habitudes');
        $threeDaysAgo = (new \DateTimeImmutable('-3 days'))->format('Y-m-d');
        $form = null;
        foreach ($crawler->filter('form[action$="/jour"]')->each(static fn ($node) => $node->form()) as $candidate) {
            if ($candidate['day']->getValue() === $threeDaysAgo) {
                $form = $candidate;
                break;
            }
        }
        self::assertNotNull($form, 'Une pastille existe pour il y a 3 jours.');
        $this->client->submit($form);
        self::assertSame(1, $logs());

        // Un jour trop ancien (20 jours) est ramené à aujourd'hui : jamais d'historique truqué lointain.
        $habitId = (int) $em->getConnection()->fetchOne('SELECT id FROM habit WHERE user_id = ? ORDER BY id LIMIT 1', [$user->getId()]);
        $this->client->request('POST', '/habitudes/'.$habitId.'/jour', ['_token' => $token($crawler), 'day' => (new \DateTimeImmutable('-20 days'))->format('Y-m-d')]);
        self::assertSame(1, (int) $em->getConnection()->fetchOne('SELECT COUNT(*) FROM habit_log WHERE habit_id = ? AND day = ?', [$habitId, (new \DateTimeImmutable('today'))->format('Y-m-d')]));

        // Retirer l'habitude supprime aussi ses jours.
        $crawler = $this->client->request('GET', '/habitudes');
        $this->client->submit($crawler->filter('form[action="/habitudes/'.$habitId.'/supprimer"]')->form());
        self::assertSame(1, $habits());
        self::assertSame(0, $logs());
    }

    /** Les habitudes sont privées. */
    public function testHabitsArePrivate(): void
    {
        $alice = $this->createUser();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $habit = new \App\Entity\Habit($alice, 'Habitude secrète');
        $em->persist($habit);
        $em->flush();
        $habitId = $habit->getId();

        $this->client->loginUser($this->createUser());
        $crawler = $this->client->request('GET', '/habitudes');
        self::assertSelectorTextNotContains('main', 'Habitude secrète');
        $token = $crawler->filter('input[name="_token"]')->first()->attr('value');
        $this->client->request('POST', '/habitudes/'.$habitId.'/jour', ['_token' => $token]);
        $this->client->request('POST', '/habitudes/'.$habitId.'/supprimer', ['_token' => $token]);

        self::assertSame(0, (int) $em->getConnection()->fetchOne('SELECT COUNT(*) FROM habit_log WHERE habit_id = ?', [$habitId]));
        self::assertSame(1, (int) $em->getConnection()->fetchOne('SELECT COUNT(*) FROM habit WHERE id = ?', [$habitId]));
    }

    /** L'écran Aujourd'hui montre l'eau et les habitudes, même sans données de montre. */
    public function testTodayShowsWaterAndHabitsEvenWithoutWatchData(): void
    {
        $user = $this->createUser();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist(new \App\Entity\Habit($user, 'Marcher 8 000 pas'));
        $em->flush();
        $this->client->loginUser($user);

        $this->client->request('GET', '/app');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Hydratation');
        self::assertSelectorTextContains('main', 'Marcher 8 000 pas');
        self::assertSelectorExists('nav a[href="/habitudes"]', 'Habitudes est dans le menu principal.');
    }

    /** Le conseil d'habitudes de l'IA demande une clé d'IA et un jeton CSRF. */
    public function testHabitAdviceNeedsAnAiKeyAndCsrf(): void
    {
        $this->client->loginUser($this->createUser());
        $crawler = $this->client->request('GET', '/habitudes');
        self::assertSelectorTextContains('main', 'ont besoin de votre clé API d\'IA');

        $this->client->request('POST', '/coach/conseil-habitudes');
        self::assertResponseStatusCodeSame(403, 'Sans jeton CSRF : refusé.');

        $token = $crawler->filter('input[name="_token"]')->first()->attr('value');
        $this->client->request('POST', '/coach/conseil-habitudes', ['_token' => $token]);
        self::assertResponseStatusCodeSame(409, 'Sans clé d\'IA : message clair, aucune donnée envoyée.');
    }

    /** Le coach voit l'eau et les habitudes (avec la série en cours). */
    public function testCoachContextIncludesWaterAndHabits(): void
    {
        $user = $this->createUser();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist(new \App\Entity\WaterLog($user, 750, new \DateTimeImmutable('today 00:05')));
        $habit = new \App\Entity\Habit($user, 'Étirements du soir');
        $em->persist($habit);
        $em->persist(new \App\Entity\HabitLog($habit, new \DateTimeImmutable('today')));
        $em->persist(new \App\Entity\HabitLog($habit, new \DateTimeImmutable('yesterday')));
        $em->flush();

        $context = static::getContainer()->get(\App\Coach\CoachContextBuilder::class)->build($user);

        self::assertStringContainsString('## Hydratation, 7 derniers jours', $context);
        self::assertStringContainsString('750 ml', $context);
        self::assertStringContainsString('## Habitudes du quotidien', $context);
        self::assertStringContainsString('Étirements du soir : série en cours 2 jour(s)', $context);
        self::assertStringContainsString('aujourd\'hui : faite', $context);
    }

    /** Export RGPD, effacement et historiques couvrent l'eau et les habitudes. */
    public function testWaterAndHabitsAreExportedErasedAndInHistory(): void
    {
        $user = $this->createUser();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist(new \App\Entity\WaterLog($user, 1500, new \DateTimeImmutable('yesterday 10:00')));
        $habit = new \App\Entity\Habit($user, 'Respiration', 'breathing');
        $em->persist($habit);
        $em->persist(new \App\Entity\HabitLog($habit, new \DateTimeImmutable('yesterday')));
        $em->flush();
        $this->client->loginUser($user);

        $this->client->request('GET', '/reglages/export');
        $data = json_decode($this->client->getResponse()->getContent(), true);
        self::assertSame(1500, $data['water'][0]['amount_ml']);
        self::assertSame('Respiration', $data['habits'][0]['name']);
        self::assertSame('breathing', $data['habits'][0]['catalog_key']);
        self::assertCount(1, $data['habits'][0]['days_done']);

        $this->client->request('GET', '/historique');
        self::assertSelectorExists('#h-water');
        self::assertSelectorExists('#h-habits');
        self::assertSelectorTextContains('main', '1,50 L');
        self::assertSelectorTextContains('main', '1 habitude');
        $this->client->request('GET', '/nutrition/historique');
        self::assertSelectorExists('#h-water');

        $crawler = $this->client->request('GET', '/reglages');
        $this->client->submit($crawler->filter('form[action="/reglages/effacer-donnees"]')->form());
        $em->clear();
        foreach (['water_log', 'habit'] as $table) {
            self::assertSame(0, (int) $em->getConnection()->fetchOne("SELECT COUNT(*) FROM $table WHERE user_id = ?", [$user->getId()]), $table);
        }
        self::assertSame(0, (int) $em->getConnection()->fetchOne('SELECT COUNT(*) FROM habit_log'), 'Les jours « faits » partent avec les habitudes.');
    }

    /** L'ancienne adresse /journal redirige vers /historique en gardant la période choisie. */
    public function testOldJournalAddressRedirectsToHistory(): void
    {
        $this->client->loginUser($this->createUser());

        $this->client->request('GET', '/journal?jours=60');

        self::assertResponseRedirects('/historique?jours=60', 301);
    }

    /** Chaque thème a son historique, avec ses propres données et un bouton vers l'Historique total. */
    public function testThemeHistoriesShowTheirOwnDataAndLinkToTheTotalHistory(): void
    {
        $user = $this->createUser();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $yesterday = new \DateTimeImmutable('-1 day 08:00');
        $em->persist((new \App\Entity\WellnessDay($user, new \DateTimeImmutable('-1 day')))->hydrate(['sleepSecs' => 7 * 3600, 'hrv' => 61]));
        $em->persist((new \App\Entity\Meal($user, 'Porridge du matin', $yesterday))->setMacros(450, 15, 70, 10, null));
        $em->persist((new \App\Entity\Activity($user, 'a1', $yesterday))->hydrate(['type' => 'TrailRun', 'name' => 'Sortie du matin', 'moving_time' => 3600]));
        $em->persist(new \App\Entity\WorkoutSet($user, new \DateTimeImmutable('-1 day'), 'Squat', 8, 80.0));
        $em->flush();
        $this->client->loginUser($user);

        $expectations = [
            '/recup/historique' => 'Nuit par nuit',
            '/sport/historique' => 'Sortie du matin',
            '/nutrition/historique' => 'Porridge du matin',
        ];
        foreach ($expectations as $url => $text) {
            $this->client->request('GET', $url);
            self::assertResponseIsSuccessful($url);
            self::assertSelectorTextContains('main', $text);
            self::assertSelectorExists('main a[href="/historique"]', "$url doit proposer l'Historique total");
        }

        // Le sport liste aussi les séries de musculation ; la nutrition ne montre PAS le sport (chaque thème garde sa partie).
        $this->client->request('GET', '/sport/historique');
        self::assertSelectorTextContains('main', 'Squat');
        $this->client->request('GET', '/nutrition/historique');
        self::assertSelectorTextNotContains('main', 'Sortie du matin');
    }

    /** L'onglet Outdoor ne montre pas la musculation et propose un filtre par sport. */
    public function testOutdoorTabHidesStrengthAndFiltersBySport(): void
    {
        $user = $this->createUser();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist((new \App\Entity\Activity($user, 'o1', new \DateTimeImmutable('-1 day 08:00')))->hydrate(['type' => 'TrailRun', 'name' => 'Sortie trail', 'moving_time' => 3600]));
        $em->persist((new \App\Entity\Activity($user, 'o2', new \DateTimeImmutable('-2 days 08:00')))->hydrate(['type' => 'Ride', 'name' => 'Sortie vélo', 'moving_time' => 5400]));
        $em->persist((new \App\Entity\Activity($user, 'o3', new \DateTimeImmutable('-3 days 08:00')))->hydrate(['type' => 'WeightTraining', 'name' => 'Séance de gainage', 'moving_time' => 2400]));
        $em->flush();
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/sport');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Sortie trail');
        self::assertSelectorTextContains('main', 'Sortie vélo');
        self::assertSelectorTextNotContains('main', 'Séance de gainage');
        self::assertCount(3, $crawler->filter('nav[aria-label="Filtrer par sport"] a'), 'Tous + Trail + Vélo');

        $this->client->request('GET', '/sport?sport=Ride');
        self::assertSelectorTextContains('main', 'Sortie vélo');
        self::assertSelectorTextNotContains('main', 'Sortie trail');
        self::assertSelectorTextContains('a.chip[aria-current="true"]', 'Vélo');

        $this->client->request('GET', '/sport?sport=Inconnu'); // sport inconnu : on retombe sur « Tous »
        self::assertSelectorTextContains('main', 'Sortie trail');
        self::assertSelectorTextContains('main', 'Sortie vélo');
    }

    /** Les types d'activité venant d'Intervals.icu (anglais) sont affichés en français ; un type inconnu reste lisible. */
    public function testActivityTypesAreTranslatedForDisplay(): void
    {
        $twig = static::getContainer()->get('twig');
        $render = static fn (string $type): string => $twig->createTemplate('{{ type|activity_type }}')->render(['type' => $type]);

        self::assertSame('Trail', $render('TrailRun'));
        self::assertSame('Musculation', $render('WeightTraining'));
        self::assertSame('Randonnée', $render('Hike'));
        self::assertSame('KayakingSpecial', $render('KayakingSpecial'));
    }
}
