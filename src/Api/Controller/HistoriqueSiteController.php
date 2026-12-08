<?php

declare(strict_types=1);

namespace App\Api\Controller;

use ApiPlatform\Doctrine\Orm\Util\QueryNameGenerator;
use App\Api\Extension\EntrepriseScopeExtension;
use App\Doctrine\Extension\ActivityPlanningExtension;
use App\Doctrine\Extension\CurrentUserExtension;
use App\Domain\ActivityPlanning\Entity\ActivityPlanning;
use App\Domain\ActivityPlanning\Service\EtatTravaux;
use App\Domain\Menu\Service\PermissionChecker;
use App\Domain\PermitTravail\Entity\PermitTravail;
use App\Domain\PermitTravail\Enum\StatutPermitTravail;
use App\Domain\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Historique des travaux par site, recherché par code ou nom. Les mêmes restrictions que les listes
 * des planifications et des permis s'appliquent. L'état des travaux d'une planification visible tient
 * compte de tous ses permis, pour être le même pour chaque profil (la DG ne liste pas les permis).
 */
class HistoriqueSiteController extends AbstractController
{
    private const MAX_SITES = 20;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ActivityPlanningExtension $planningScope,
        private readonly CurrentUserExtension $permitScope,
        private readonly EntrepriseScopeExtension $entrepriseScope,
        private readonly PermissionChecker $permissionChecker,
    ) {}

    #[Route('/api/historique-sites', name: 'historique_sites', methods: ['GET'])]
    public function __invoke(Request $request): JsonResponse
    {
        $this->denyAccessUnlessGranted('ACTIVITY_PLANNING_VIEW');

        $query = trim($request->query->getString('q'));
        if (mb_strlen($query) < 2) {
            return $this->json(['sites' => [], 'tronque' => false]);
        }

        $matches = static fn (?string $value): bool => $value !== null && mb_stripos($value, $query) !== false;

        /** @var array<string, array{codeSite: string, nomSite: string, travaux: array<string, array<string, mixed>>}> $sites */
        $sites = [];

        foreach ($this->plannings() as $planning) {
            $planningSites = $planning->getSites() ?: [['codeSite' => $planning->getSiteCode(), 'nomSite' => $planning->getSiteName()]];
            foreach ($planningSites as $site) {
                $code = (string) ($site['codeSite'] ?? '');
                $name = (string) ($site['nomSite'] ?? '');
                if ($code === '' || (!$matches($code) && !$matches($name))) {
                    continue;
                }
                $sites[$code] ??= ['codeSite' => $code, 'nomSite' => $name, 'travaux' => []];
                $sites[$code]['travaux']['planification-' . $planning->getId()] = [
                    'planificationId' => $planning->getId(),
                    'projet'          => $planning->getProcess(),
                    'prestataire'     => $planning->getProvider(),
                    'dateDebut'       => $planning->getExpectedStartDate()?->format('Y-m-d'),
                    'dateFin'         => $planning->getExpectedEndDate()?->format('Y-m-d'),
                    'statut'          => $planning->getStatus(),
                    'permis'          => [],
                ];
            }
        }

        foreach ($this->permits($query, array_map('strval', array_keys($sites))) as $permit) {
            $code = (string) $permit->getCodeSite();
            $plan = $permit->getPlanPrevention();
            $sites[$code] ??= ['codeSite' => $code, 'nomSite' => (string) $plan?->getLocalite(), 'travaux' => []];

            $key = 'planification-' . $plan?->getPlanificationId();
            if (!isset($sites[$code]['travaux'][$key])) {
                // Permis sans planification visible : les travaux sont décrits par son plan de prévention.
                $key = 'plan-' . $plan?->getId();
                $sites[$code]['travaux'][$key] ??= [
                    'planificationId' => null,
                    'projet'          => $plan?->getActivitePlanifiee(),
                    'prestataire'     => $permit->getCreatedBy()?->getEntreprise()?->getNom(),
                    'dateDebut'       => $plan?->getDateDebut()?->format('Y-m-d'),
                    'dateFin'         => $plan?->getDateFin()?->format('Y-m-d'),
                    'statut'          => null,
                    'permis'          => [],
                ];
            }

            $sites[$code]['travaux'][$key]['permis'][] = [
                'id'        => $permit->getId()?->toRfc4122(),
                'reference' => $permit->getReference(),
                'type'      => $permit->getType()?->value,
                'statut'    => $permit->getStatut(),
            ];
        }

        ksort($sites, SORT_STRING);
        $shown = array_slice($sites, 0, self::MAX_SITES, true);
        $progress = $this->permitStatuses($shown);

        $result = [];
        foreach ($shown as $site) {
            $statuses = $progress[$site['codeSite']] ?? [];
            $travaux = array_map(static function (array $work) use ($statuses): array {
                $work['etat'] = EtatTravaux::de(
                    $work['statut'],
                    $work['planificationId'] !== null
                        ? $statuses[$work['planificationId']] ?? []
                        : array_column($work['permis'], 'statut'),
                );
                $work['permis'] = array_map(
                    static fn (array $permit): array => ['statut' => $permit['statut']->value] + $permit,
                    $work['permis'],
                );
                unset($work['statut']);

                return $work;
            }, array_values($site['travaux']));
            usort($travaux, static fn (array $a, array $b): int => strcmp((string) $b['dateDebut'], (string) $a['dateDebut']));

            $result[] = ['codeSite' => $site['codeSite'], 'nomSite' => $site['nomSite'], 'travaux' => $travaux];
        }

        return $this->json(['sites' => $result, 'tronque' => count($sites) > self::MAX_SITES]);
    }

    /**
     * Statuts (sans autre information) de tous les permis des planifications déjà visibles.
     *
     * @param array<array{codeSite: string, travaux: array<string, array<string, mixed>>}> $sites
     *
     * @return array<string, array<int, list<StatutPermitTravail>>> code site, puis planification
     */
    private function permitStatuses(array $sites): array
    {
        $codes = array_column($sites, 'codeSite');
        $ids = [];
        foreach ($sites as $site) {
            array_push($ids, ...array_filter(array_column($site['travaux'], 'planificationId')));
        }
        if ($ids === []) {
            return [];
        }

        /** @var list<PermitTravail> $permits */
        $permits = $this->entityManager->getRepository(PermitTravail::class)->createQueryBuilder('t')
            ->join('t.planPrevention', 'plan')
            ->andWhere('t.codeSite IN (:codes)')
            ->andWhere('plan.planificationId IN (:ids)')
            ->setParameter('codes', $codes)
            ->setParameter('ids', array_values(array_unique($ids)))
            ->getQuery()
            ->getResult();

        $statuses = [];
        foreach ($permits as $permit) {
            $statuses[$permit->getCodeSite()][$permit->getPlanPrevention()->getPlanificationId()][] = $permit->getStatut();
        }

        return $statuses;
    }

    /** @return list<ActivityPlanning> */
    private function plannings(): array
    {
        $qb = $this->entityManager->getRepository(ActivityPlanning::class)->createQueryBuilder('p');
        $names = new QueryNameGenerator();
        $this->planningScope->applyToCollection($qb, $names, ActivityPlanning::class);
        $this->entrepriseScope->applyToCollection($qb, $names, ActivityPlanning::class);

        return $qb->getQuery()->getResult();
    }

    /**
     * @param list<string> $codes sites déjà trouvés dans les planifications
     *
     * @return list<PermitTravail>
     */
    private function permits(string $query, array $codes): array
    {
        $user = $this->getUser();
        if (!$user instanceof User || !$this->permissionChecker->isGranted($user->getRoles(), '/permits-travail', 'VIEW')) {
            return [];
        }

        $qb = $this->entityManager->getRepository(PermitTravail::class)->createQueryBuilder('t');
        $condition = 'LOWER(t.codeSite) LIKE :search';
        $qb->setParameter('search', '%' . addcslashes(mb_strtolower($query), '%_\\') . '%');
        if ($codes !== []) {
            $condition .= ' OR t.codeSite IN (:codes)';
            $qb->setParameter('codes', $codes);
        }
        $qb->andWhere($condition);

        $names = new QueryNameGenerator();
        $this->permitScope->applyToCollection($qb, $names, PermitTravail::class);
        $this->entrepriseScope->applyToCollection($qb, $names, PermitTravail::class);

        return $qb->getQuery()->getResult();
    }
}
