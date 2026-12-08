<?php

declare(strict_types=1);

namespace App\Api\Controller;

use App\Domain\PlanPrevention\Entity\PlanPrevention;
use App\Domain\PlanPrevention\Service\GotenbergPdfService;
use App\Domain\PlanPrevention\Service\ModopAnalyseTableBuilder;
use App\Domain\PlanPrevention\Service\ModopSpreadsheet;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Routing\Attribute\Route;

/** Mode opératoire d'un plan de prévention : tableau téléchargeable, modèle Excel et lecture du modèle. */
class ModopController extends AbstractController
{
    private const XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
    private const MAX_IMPORT_BYTES = 2 * 1024 * 1024;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ModopAnalyseTableBuilder $tableBuilder,
        private readonly ModopSpreadsheet $spreadsheet,
        private readonly GotenbergPdfService $pdfService,
    ) {}

    #[Route(
        '/api/plans-prevention/{planId}/modop-analyse.{format}',
        name: 'plan_prevention_modop_analyse',
        requirements: ['format' => 'xlsx|pdf'],
        methods: ['GET'],
    )]
    public function analyse(string $planId, string $format): Response
    {
        $plan = $this->entityManager->find(PlanPrevention::class, $planId);
        if (!$plan instanceof PlanPrevention) {
            throw new NotFoundHttpException('plan_prevention.not_found');
        }

        $this->denyAccessUnlessGranted('PLAN_PREVENTION_VIEW', $plan);

        $rows = $this->tableBuilder->build($plan);
        $name = 'MODOP_' . preg_replace('/[^a-zA-Z0-9\-]/', '_', $plan->getReference() ?? 'plan_prevention');

        if ($format === 'xlsx') {
            return $this->download($this->spreadsheet->table($rows), self::XLSX, $name . '.xlsx');
        }

        $html = $this->renderView('pdf/modop_analyse_pdf.html.twig', [
            'plan'        => $plan,
            'rows'        => $rows,
            'generatedAt' => new \DateTimeImmutable(),
        ]);

        return $this->download($this->pdfService->htmlToPdf($html, landscape: true), 'application/pdf', $name . '.pdf');
    }

    #[Route('/api/modop/modele.xlsx', name: 'modop_template', methods: ['GET'])]
    public function template(): Response
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');

        return $this->download($this->spreadsheet->template(), self::XLSX, 'modele_mode_operatoire.xlsx');
    }

    /** Lit le fichier et renvoie les phases : rien n'est enregistré ici. */
    #[Route('/api/modop/import', name: 'modop_import', methods: ['POST'])]
    public function import(Request $request): JsonResponse
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');

        $file = $request->files->get('file');

        try {
            if (!$file instanceof UploadedFile || !$file->isValid()) {
                throw new UnprocessableEntityHttpException('file_required');
            }
            if (strtolower($file->getClientOriginalExtension()) !== 'xlsx') {
                throw new UnprocessableEntityHttpException('modop_import_invalid_file');
            }
            if ($file->getSize() > self::MAX_IMPORT_BYTES) {
                throw new UnprocessableEntityHttpException('file_too_large');
            }

            return $this->json($this->spreadsheet->parse($file->getPathname()));
        } catch (UnprocessableEntityHttpException $e) {
            // Hors debug, Symfony masque le message : le code doit parvenir à l'écran pour être expliqué.
            return $this->json(['detail' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    private function download(string $content, string $type, string $filename): Response
    {
        return new Response($content, Response::HTTP_OK, [
            'Content-Type'        => $type,
            'Content-Disposition' => sprintf('attachment; filename="%s"', $filename),
            'Cache-Control'       => 'private, no-store',
        ]);
    }
}
