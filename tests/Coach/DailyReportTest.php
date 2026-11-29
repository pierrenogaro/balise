<?php

namespace App\Tests\Coach;

use App\Coach\AiClient;
use App\Coach\AiConfig;
use App\Coach\AiException;
use App\Coach\DailyReportGenerator;
use App\Entity\Activity;
use App\Entity\DailyReport;
use App\Entity\User;
use App\Entity\WellnessDay;
use App\Repository\DailyReportRepository;
use App\Repository\ProfileRepository;
use App\Security\SecretBox;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** Faux client d'IA : renvoie un texte, ou échoue, sans jamais appeler Internet. */
final class FakeAi extends AiClient
{
    public int $calls = 0;

    public function __construct(private ?string $answer, private bool $fail = false)
    {
    }

    public function complete(AiConfig $config, string|array $system, array $messages, int $maxTokens = 1024): string
    {
        ++$this->calls;
        if ($this->fail) {
            throw new AiException('panne simulée');
        }

        return (string) $this->answer;
    }
}

final class DailyReportTest extends KernelTestCase
{
    private ?User $user = null;

    protected function setUp(): void
    {
        self::bootKernel();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $this->user = (new User())->setEmail('rep-'.bin2hex(random_bytes(4)).'@example.test')->setPassword('x');
        $em->persist($this->user);
        foreach ([0 => ['sleepSecs' => 7 * 3600 + 1800, 'hrv' => 64, 'restingHR' => 51], 1 => ['sleepSecs' => 6 * 3600, 'hrv' => 58, 'restingHR' => 54], 2 => ['sleepSecs' => 7 * 3600, 'hrv' => 60, 'restingHR' => 53]] as $d => $data) {
            $em->persist((new WellnessDay($this->user, new \DateTimeImmutable("-$d days")))->hydrate($data));
        }
        $act = new Activity($this->user, 'rep-1', new \DateTimeImmutable('yesterday 09:00'));
        $act->hydrate(['type' => 'Run', 'name' => 'Footing du matin', 'moving_time' => 3000, 'distance' => 8200, 'icu_training_load' => 55]);
        $em->persist($act);
        $em->flush();
    }

    protected function tearDown(): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        if ($this->user && ($u = $em->find(User::class, $this->user->getId()))) {
            $em->remove($u);
            $em->flush();
        }
        parent::tearDown();
    }

    private function generator(AiClient $ai): DailyReportGenerator
    {
        $c = static::getContainer();

        return new DailyReportGenerator(
            $c->get(EntityManagerInterface::class), $c->get(DailyReportRepository::class), $c->get(\App\Security\CredentialsProvider::class), $ai,
            $c->get(\App\Coach\CoachContextBuilder::class), $c->get(\App\Health\HealthSnapshotFactory::class), $c->get(\App\Repository\ActivityRepository::class),
            $c->get(\App\Repository\MealRepository::class), $c->get(ProfileRepository::class), $c->get(\Psr\Log\LoggerInterface::class),
        );
    }

    private function giveAiKey(): void
    {
        $c = static::getContainer();
        $profile = $c->get(ProfileRepository::class)->getOrCreate($this->user);
        $profile->setAiApiKeyEnc($c->get(SecretBox::class)->encrypt('sk-ant-api03-fakeKeyForTestsOnly'));
        $c->get(EntityManagerInterface::class)->flush();
    }

    public function testRulesReportIsFactualAndMentionsEachPart(): void
    {
        $text = $this->generator(new FakeAi(null))->rulesReport($this->user);

        self::assertStringContainsString('**Forme**', $text);
        self::assertStringContainsString('/100', $text);
        self::assertStringContainsString('**Récupération**', $text);
        self::assertStringContainsString('sommeil 7,5 h', $text);
        self::assertStringContainsString('Footing du matin', $text, 'La séance d\'hier doit apparaître.');
        self::assertStringContainsString('8,2 km', $text);
        self::assertStringContainsString('**Aujourd\'hui**', $text);
    }

    public function testWithoutAiKeyNoAiCallIsMadeAndReportIsRulesBased(): void
    {
        $ai = new FakeAi('SHOULD NOT BE USED');
        $report = $this->generator($ai)->generate($this->user);

        self::assertSame(0, $ai->calls, 'Sans clé d\'IA, aucune donnée ne doit partir chez un fournisseur.');
        self::assertSame(DailyReport::SOURCE_RULES, $report->getSource());
    }

    public function testWithAiKeyTheAiWritesTheReport(): void
    {
        $this->giveAiKey();
        $ai = new FakeAi("- **Hier** : un footing.\n- **Aujourd'hui** : récupération.");
        $report = $this->generator($ai)->generate($this->user);

        self::assertSame(1, $ai->calls);
        self::assertTrue($report->isAi());
        self::assertStringContainsString('footing', $report->getContent());
    }

    public function testAiFailureFallsBackToRulesInsteadOfLosingTheReport(): void
    {
        $this->giveAiKey();
        $report = $this->generator(new FakeAi(null, true))->generate($this->user);

        self::assertSame(DailyReport::SOURCE_RULES, $report->getSource());
        self::assertStringContainsString('**Forme**', $report->getContent());
    }

    public function testOneReportPerDayUnlessForced(): void
    {
        $this->giveAiKey();
        $ai = new FakeAi('Premier bilan');
        $gen = $this->generator($ai);
        $first = $gen->generate($this->user);
        $again = $gen->generate($this->user);

        self::assertSame(1, $ai->calls, 'Un second appel le même jour ne doit pas relancer l\'IA.');
        self::assertSame($first->getContent(), $again->getContent());

        $ai2 = new FakeAi('Bilan actualisé');
        $forced = $this->generator($ai2)->generate($this->user, true, true);
        self::assertSame('Bilan actualisé', $forced->getContent());
        $em = static::getContainer()->get(EntityManagerInterface::class);
        self::assertSame(1, (int) $em->getConnection()->fetchOne('SELECT COUNT(*) FROM daily_report WHERE user_id = ?', [$this->user->getId()]));
    }

    public function testNoDataGivesAnHonestMessageNotInventedNumbers(): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->createQuery('DELETE FROM App\Entity\WellnessDay w WHERE w.user = :u')->setParameter('u', $this->user)->execute();
        $em->createQuery('DELETE FROM App\Entity\Activity a WHERE a.user = :u')->setParameter('u', $this->user)->execute();
        $em->clear();
        $user = $em->find(User::class, $this->user->getId());
        $text = $this->generator(new FakeAi(null))->rulesReport($user);

        self::assertStringContainsString('pas assez de données', $text);
        self::assertStringContainsString('aucune séance enregistrée', $text);
        self::assertStringNotContainsString('/100 (', $text);
    }
}
