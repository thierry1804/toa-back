<?php

declare(strict_types=1);

namespace App\Api\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Domain\Intervention\Entity\Intervention;
use App\Domain\Intervention\Enum\StatutIntervention;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Validation de l'évaluation d'une intervention : réponse à « Les dangers sont-ils efficacement
 * maîtrisés ? ». « Non » exige l'évaluation des dangers, avec les mêmes règles que pour un permis.
 */
final class EvaluationRisqueValiderProcessor implements ProcessorInterface
{
    private const RANG = ['rouge' => 3, 'jaune' => 2, 'vert' => 1];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly RequestStack $requestStack,
        #[Autowire(service: 'api_platform.doctrine.orm.state.persist_processor')]
        private readonly ProcessorInterface $persistProcessor,
    ) {}

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): mixed
    {
        $intervention = $data instanceof Intervention
            ? $data
            : $this->entityManager->find(Intervention::class, $uriVariables['id'] ?? null);

        if (!$intervention instanceof Intervention) {
            throw new UnprocessableEntityHttpException('intervention.not_found');
        }

        // Une intervention déjà en cours ou terminée ne revient pas en arrière.
        if ($intervention->getStatut() !== StatutIntervention::EN_PREPARATION) {
            throw new UnprocessableEntityHttpException('intervention.evaluation_deja_validee');
        }

        $body = json_decode((string) $this->requestStack->getCurrentRequest()?->getContent(), true);
        $maitrises = is_array($body) ? $body['dangersMaitrises'] ?? null : null;
        if (!is_bool($maitrises)) {
            throw new UnprocessableEntityHttpException('intervention.dangers_reponse_requise');
        }

        $intervention->repondreDangers($maitrises, $maitrises ? null : $this->evaluation($body['evaluationDangers'] ?? null));
        $intervention->setStatut(StatutIntervention::EVALUATION_COMPLETE);

        return $this->persistProcessor->process($intervention, $operation, $uriVariables, $context);
    }

    /** @return list<array{dangers: string, moyensMaitrise: string, evaluationPreliminaire: string, evaluationFinale: string}> */
    private function evaluation(mixed $entries): array
    {
        if (!is_array($entries) || $entries === []) {
            throw new UnprocessableEntityHttpException('intervention.evaluation_dangers_requise');
        }

        $result = [];
        foreach ($entries as $entry) {
            $clean = [];
            foreach (['dangers', 'moyensMaitrise', 'evaluationPreliminaire', 'evaluationFinale'] as $field) {
                $value = is_array($entry) ? $entry[$field] ?? null : null;
                if (!is_string($value) || trim($value) === '') {
                    throw new UnprocessableEntityHttpException('intervention.evaluation_dangers_incomplete');
                }
                $clean[$field] = trim($value);
            }

            $preliminaire = self::RANG[$clean['evaluationPreliminaire']] ?? null;
            $finale = self::RANG[$clean['evaluationFinale']] ?? null;
            if ($preliminaire === null || $finale === null) {
                throw new UnprocessableEntityHttpException('intervention.evaluation_dangers_incomplete');
            }
            if ($finale >= $preliminaire) {
                throw new UnprocessableEntityHttpException('intervention.evaluation_sans_reduction');
            }

            $result[] = $clean;
        }

        return $result;
    }
}
