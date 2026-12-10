<?php

declare(strict_types=1);

namespace App\Doctrine\Extension;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use App\Domain\PermitTravail\Entity\PermitTravail;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Uid\Uuid;

/**
 * Filtre GET /api/permits-travail?groupeId={uuid}.
 *
 * `groupeId` n'est pas une colonne mappée sur PermitTravail : c'est un id
 * calculé (cf. PermitTravail::getGroupeId()) dérivé de la relation OneToOne
 * inverse vers PermitTravailGroupe (côté Général, Hauteur OU Électrique), donc
 * ApiFilter(SearchFilter::class) ne peut pas le cibler directement. On filtre
 * ici via un JOIN sur les trois places possibles du groupe.
 */
class PermitTravailGroupeFilterExtension implements QueryCollectionExtensionInterface
{
    public function applyToCollection(
        QueryBuilder $queryBuilder,
        QueryNameGeneratorInterface $queryNameGenerator,
        string $resourceClass,
        ?Operation $operation = null,
        array $context = [],
    ): void {
        if ($resourceClass !== PermitTravail::class) {
            return;
        }

        $groupeId = $context['filters']['groupeId'] ?? null;
        if ($groupeId === null || $groupeId === '') {
            return;
        }

        $root = $queryBuilder->getRootAliases()[0];

        if (!is_string($groupeId) || !Uuid::isValid($groupeId)) {
            // UUID malformé : aucun résultat, jamais d'erreur 500 (comportement
            // identique à un groupe inexistant).
            $queryBuilder->andWhere('1 = 0');

            return;
        }

        $paramName  = $queryNameGenerator->generateParameterName('groupeId');
        $conditions = [];

        foreach (['groupeAsGeneral', 'groupeAsHauteur', 'groupeAsElectrique'] as $association) {
            $alias = $queryNameGenerator->generateJoinAlias($association);
            $queryBuilder->leftJoin(sprintf('%s.%s', $root, $association), $alias);
            $conditions[] = sprintf('%s.id = :%s', $alias, $paramName);
        }

        $queryBuilder
            ->andWhere($queryBuilder->expr()->orX(...$conditions))
            ->setParameter($paramName, Uuid::fromString($groupeId));
    }
}
