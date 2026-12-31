<?php

declare(strict_types=1);

namespace App\Api\Controller;

use App\Domain\Dashboard\Entity\CustomKpiDefinition;
use App\Domain\Dashboard\Repository\CustomKpiDefinitionRepository;
use App\Domain\Dashboard\Service\CustomKpiQueryService;
use App\Domain\Dashboard\Service\CustomKpiRegistry;
use App\Domain\User\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('DASHBOARD_KPIS_VIEW')]
class CustomKpiController extends AbstractController
{
    public function __construct(
        private readonly CustomKpiDefinitionRepository $repository,
        private readonly CustomKpiQueryService $queryService,
        private readonly EntityManagerInterface $entityManager,
        private readonly Security $security,
    ) {}

    #[Route('/api/dashboard/custom-kpis/options', name: 'custom_kpi_options', methods: ['GET'])]
    public function options(): JsonResponse
    {
        return $this->json(CustomKpiRegistry::toOptionsArray());
    }

    #[Route('/api/dashboard/custom-kpis', name: 'custom_kpi_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        return $this->json(array_map(self::toArray(...), $this->repository->findAllOrdered()));
    }

    #[Route('/api/dashboard/custom-kpis', name: 'custom_kpi_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $fields = $this->parseAndValidate($request);
        if ($fields instanceof JsonResponse) {
            return $fields;
        }

        $def = (new CustomKpiDefinition())
            ->setLabel($fields['label'])
            ->setEntite($fields['entite'])
            ->setDimension($fields['dimension'])
            ->setMetrique($fields['metrique'])
            ->setStatutFiltre($fields['statutFiltre'])
            ->setDisplayType($fields['displayType'])
            ->setSortOrder($fields['sortOrder'])
            ->setTopN($fields['topN'])
            ->setColorTheme($fields['colorTheme'])
            ->setShowDataLabels($fields['showDataLabels'])
            ->setCreatedBy($this->currentUser());

        $this->entityManager->persist($def);
        $this->entityManager->flush();

        return $this->json(self::toArray($def), 201);
    }

    #[Route('/api/dashboard/custom-kpis/{id}', name: 'custom_kpi_update', methods: ['PATCH'])]
    public function update(string $id, Request $request): JsonResponse
    {
        $def = $this->repository->find($id);
        if (!$def instanceof CustomKpiDefinition) {
            throw $this->createNotFoundException();
        }

        $fields = $this->parseAndValidate($request);
        if ($fields instanceof JsonResponse) {
            return $fields;
        }

        $def->setLabel($fields['label'])
            ->setEntite($fields['entite'])
            ->setDimension($fields['dimension'])
            ->setMetrique($fields['metrique'])
            ->setStatutFiltre($fields['statutFiltre'])
            ->setDisplayType($fields['displayType'])
            ->setSortOrder($fields['sortOrder'])
            ->setTopN($fields['topN'])
            ->setColorTheme($fields['colorTheme'])
            ->setShowDataLabels($fields['showDataLabels']);

        $this->entityManager->flush();

        return $this->json(self::toArray($def));
    }

    #[Route('/api/dashboard/custom-kpis/{id}', name: 'custom_kpi_delete', methods: ['DELETE'])]
    public function delete(string $id): JsonResponse
    {
        $def = $this->repository->find($id);
        if (!$def instanceof CustomKpiDefinition) {
            throw $this->createNotFoundException();
        }

        $this->entityManager->remove($def);
        $this->entityManager->flush();

        return $this->json(null, 204);
    }

    #[Route('/api/dashboard/custom-kpis/{id}/data', name: 'custom_kpi_data', methods: ['GET'])]
    public function data(string $id, Request $request): JsonResponse
    {
        $def = $this->repository->find($id);
        if (!$def instanceof CustomKpiDefinition) {
            throw $this->createNotFoundException();
        }

        $codeSite  = $request->query->get('codeSite')  ?: null;
        $periode   = $request->query->get('periode')   ?: null;
        $dateDebut = $this->parseDate($request->query->get('dateDebut'));
        $dateFin   = $this->parseDate($request->query->get('dateFin'));

        return $this->json([
            'rows'   => $this->queryService->compute($def, $codeSite, $periode, $dateDebut, $dateFin),
            'isPct'  => $def->getMetrique() === 'percentage',
        ]);
    }

    /** @return array{label: string, entite: string, dimension: string, metrique: string, statutFiltre: ?string, displayType: string, sortOrder: string, topN: ?int, colorTheme: string, showDataLabels: bool}|JsonResponse */
    private function parseAndValidate(Request $request): array|JsonResponse
    {
        $data           = json_decode($request->getContent(), true) ?? [];
        $label          = trim((string) ($data['label'] ?? ''));
        $entite         = (string) ($data['entite'] ?? '');
        $dimension      = (string) ($data['dimension'] ?? '');
        $metrique       = (string) ($data['metrique'] ?? '');
        $statut         = isset($data['statutFiltre']) && $data['statutFiltre'] !== '' ? (string) $data['statutFiltre'] : null;
        $display        = (string) ($data['displayType'] ?? 'table');
        $sortOrder      = (string) ($data['sortOrder'] ?? 'valueDesc');
        $topN           = isset($data['topN']) && $data['topN'] !== '' && $data['topN'] !== null ? (int) $data['topN'] : null;
        $colorTheme     = (string) ($data['colorTheme'] ?? 'default');
        $showDataLabels = (bool) ($data['showDataLabels'] ?? false);

        if ($label === '') {
            return $this->json(['error' => 'custom_kpi_label_required'], 422);
        }

        try {
            $this->queryService->validate($entite, $dimension, $metrique, $statut, $display, $sortOrder, $colorTheme, $topN);
        } catch (\InvalidArgumentException $e) {
            return $this->json(['error' => $e->getMessage()], 422);
        }

        return [
            'label'          => $label,
            'entite'         => $entite,
            'dimension'      => $dimension,
            'metrique'       => $metrique,
            'statutFiltre'   => $statut,
            'displayType'    => $display,
            'sortOrder'      => $sortOrder,
            'topN'           => $topN,
            'colorTheme'     => $colorTheme,
            'showDataLabels' => $showDataLabels,
        ];
    }

    private function currentUser(): User
    {
        /** @var User $user */
        $user = $this->security->getUser();

        return $user;
    }

    private function parseDate(?string $raw): ?\DateTimeImmutable
    {
        if ($raw === null || $raw === '') {
            return null;
        }
        $dt = \DateTimeImmutable::createFromFormat('Y-m-d', $raw);

        return $dt !== false ? $dt : null;
    }

    private static function toArray(CustomKpiDefinition $def): array
    {
        return [
            'id'           => (string) $def->getId(),
            'label'        => $def->getLabel(),
            'entite'       => $def->getEntite(),
            'dimension'    => $def->getDimension(),
            'metrique'     => $def->getMetrique(),
            'statutFiltre' => $def->getStatutFiltre(),
            'displayType'    => $def->getDisplayType(),
            'sortOrder'      => $def->getSortOrder(),
            'topN'           => $def->getTopN(),
            'colorTheme'     => $def->getColorTheme(),
            'showDataLabels' => $def->isShowDataLabels(),
            'createdAt'      => $def->getCreatedAt()->format(\DateTimeInterface::ATOM),
        ];
    }
}
