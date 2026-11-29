<?php

namespace App\Twig;

use App\Security\CredentialsProvider;
use App\Repository\SyncStateRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Attribute\AsTwigFunction;
use Twig\Attribute\AsTwigFilter;

/** Petites fonctions utilisables dans les templates Twig. */
final class AppExtension
{
    public function __construct(
        private readonly Security $security,
        private readonly CredentialsProvider $credentials,
        private readonly SyncStateRepository $syncStates,
    ) {
    }

    /**
     * Tendance d'une valeur par rapport à la moyenne de l'utilisateur.
     *
     * @param bool|null $higherIsBetter true : monter = bien (sommeil, VFC) ; false : monter = mal (FC repos) ; null : neutre
     *
     * @return array{dir:string,pct:int,tone:string}|null null si on ne peut pas comparer
     */
    #[AsTwigFunction('trend')]
    public function trend(?float $value, ?float $average, ?bool $higherIsBetter = null): ?array
    {
        if ($value === null || $average === null || $average == 0.0) {
            return null;
        }
        $delta = ($value - $average) / abs($average) * 100;
        if (abs($delta) < 2) {
            return ['dir' => 'flat', 'pct' => 0, 'tone' => 'neutral'];
        }
        $dir = $delta > 0 ? 'up' : 'down';
        $tone = $higherIsBetter === null ? 'neutral' : (($delta > 0) === $higherIsBetter ? 'good' : 'bad');

        return ['dir' => $dir, 'pct' => (int) round(abs($delta)), 'tone' => $tone];
    }

    /** Doit-on lancer une synchro à l'ouverture de la page ? */
    #[AsTwigFunction('sync_stale')]
    public function syncStale(): bool
    {
        $user = $this->security->getUser();
        if (!$user instanceof \App\Entity\User || $this->credentials->intervalsFor($user) === null) {
            return false;
        }
        $state = $this->syncStates->findOneBy(['user' => $user]);

        return $state === null || $state->isStale(15);
    }

    /** Durée « 2 h 05 » à partir de secondes. */
    #[AsTwigFilter('duration')]
    public function duration(?int $seconds): string
    {
        if ($seconds === null) {
            return 'n/a';
        }
        $h = intdiv($seconds, 3600);
        $m = intdiv($seconds % 3600, 60);

        return $h > 0 ? sprintf('%d h %02d', $h, $m) : sprintf('%d min', $m);
    }

    /**
     * Texte riche minimal et SÛR (**gras** et listes « - ») : on échappe TOUT le HTML d'abord, puis on met en forme.
     */
    #[AsTwigFilter('rich', isSafe: ['html'])]
    public function rich(string $text): string
    {
        $out = '';
        $inList = false;
        foreach (preg_split('/\R/', trim($text)) ?: [] as $line) {
            $safe = preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', htmlspecialchars($line, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
            if (preg_match('/^\s*[-*•]\s+(.*)$/u', $safe, $m)) {
                $out .= ($inList ? '' : '<ul class="list-disc space-y-1 pl-5">').'<li>'.$m[1].'</li>';
                $inList = true;
                continue;
            }
            if ($inList) { $out .= '</ul>'; $inList = false; }
            if (trim($safe) !== '') { $out .= '<p>'.$safe.'</p>'; }
        }

        return $out.($inList ? '</ul>' : '');
    }

    /** Jour de la semaine en français (« samedi », « lundi »…). */
    #[AsTwigFilter('format_day')]
    public function formatDay(\DateTimeInterface $d): string
    {
        return ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'][(int) $d->format('w')];
    }

    /** Nombre au format français, ou « n/a » si absent (jamais 0 par défaut). */
    #[AsTwigFilter('num')]
    public function num(?float $value, int $decimals = 0): string
    {
        return $value === null ? 'n/a' : number_format($value, $decimals, ',', ' ');
    }

    /** Type d'activité Intervals.icu (anglais) traduit en français ; un type inconnu est affiché tel quel. */
    #[AsTwigFilter('activity_type')]
    public function activityType(?string $type): string
    {
        return match ($type) {
            'Run' => 'Course à pied',
            'TrailRun' => 'Trail',
            'VirtualRun' => 'Course virtuelle',
            'Hike' => 'Randonnée',
            'Walk' => 'Marche',
            'WeightTraining' => 'Musculation',
            'Workout' => 'Entraînement',
            'Crossfit' => 'CrossFit',
            'Ride' => 'Vélo',
            'VirtualRide' => 'Vélo virtuel',
            'MountainBikeRide' => 'VTT',
            'GravelRide' => 'Gravel',
            'Swim' => 'Natation',
            'Rowing' => 'Aviron',
            'AlpineSki' => 'Ski alpin',
            'NordicSki' => 'Ski de fond',
            'BackcountrySki' => 'Ski de randonnée',
            null, '' => 'Activité',
            default => $type,
        };
    }

    /** « il y a 5 min », « il y a 3 h »… (« jamais » si la date est absente) : pour l'interface d'administration. */
    #[AsTwigFilter('ago')]
    public function ago(?\DateTimeInterface $date): string
    {
        if ($date === null) {
            return 'jamais';
        }
        $seconds = max(0, time() - $date->getTimestamp());

        return match (true) {
            $seconds < 60 => 'à l\'instant',
            $seconds < 3600 => 'il y a '.intdiv($seconds, 60).' min',
            $seconds < 86400 => 'il y a '.intdiv($seconds, 3600).' h',
            $seconds < 86400 * 60 => 'il y a '.intdiv($seconds, 86400).' j',
            default => 'il y a plus de 2 mois',
        };
    }

    /** Taille lisible : 1 258 291 octets → « 1,2 Mo ». */
    #[AsTwigFilter('bytes')]
    public function bytes(int|float|null $size): string
    {
        if ($size === null) {
            return 'n/a';
        }
        $units = ['o', 'Ko', 'Mo', 'Go', 'To'];
        $i = 0;
        $size = (float) $size;
        while ($size >= 1024 && $i < count($units) - 1) {
            $size /= 1024;
            ++$i;
        }

        return number_format($size, $i === 0 ? 0 : 1, ',', ' ').' '.$units[$i];
    }
}
