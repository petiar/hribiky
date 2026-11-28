<?php

namespace App\Controller;

use App\Enum\ReportType;
use App\Repository\MushroomRepository;
use App\Service\Report\MushroomReportService;
use App\Service\Report\ReportValidationException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Hlásenia problémov s hríbikmi pre mobilnú appku — docs/api/reports.md.
 * Spätná kompatibilita: polia a kódy chýb sa len pridávajú.
 */
class MushroomReportApiController extends AbstractController
{
    private const LANGS = ['sk', 'cs', 'en'];

    /**
     * Zoznam typov hlásení s preloženými názvami — appka z neho stavia formulár, takže nový typ
     * pridaný na serveri sa v nej zobrazí bez novej verzie. Bez API kľúča (nie je pod /api/mushrooms).
     */
    #[Route('/api/report-types', name: 'api_report_types', methods: ['GET'])]
    public function types(Request $request, TranslatorInterface $translator): JsonResponse
    {
        $lang = $request->query->getString('lang', 'sk');
        if (!in_array($lang, self::LANGS, true)) {
            $lang = 'sk';
        }
        // Angličtinu web nemá — appka v angličtine dostane slovenské názvy (fallback prekladača).
        $locale = $lang === 'en' ? 'sk' : $lang;

        $types = array_map(fn (ReportType $type) => [
            'type' => $type->value,
            'label' => $translator->trans($type->labelKey(), [], 'messages', $locale),
            'help' => $translator->trans($type->helpKey(), [], 'messages', $locale),
            'requires_text' => $type->requiresText(),
            'needs_duplicate_target' => $type->needsDuplicateTarget(),
        ], ReportType::cases());

        return $this->json($types);
    }

    #[Route('/api/mushrooms/{id}/reports', name: 'api_mushroom_reports_create', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function create(
        int $id,
        Request $request,
        MushroomRepository $mushroomRepository,
        MushroomReportService $reportService,
        #[Autowire(service: 'limiter.mushroom_report')]
        RateLimiterFactoryInterface $reportLimiter,
    ): JsonResponse {
        $mushroom = $mushroomRepository->find($id);
        if (!$mushroom || !$mushroom->isPublished()) {
            return $this->json([
                'status' => 'error',
                'code' => 'mushroom_not_found',
                'message' => sprintf('Mushroom "%d" not found.', $id),
                'id' => null,
            ], Response::HTTP_NOT_FOUND);
        }

        if (!$reportLimiter->create($request->getClientIp() ?? 'unknown')->consume()->isAccepted()) {
            return $this->json([
                'status' => 'error',
                'code' => 'too_many_requests',
                'message' => 'Too many reports, try again later.',
                'id' => null,
            ], Response::HTTP_TOO_MANY_REQUESTS);
        }

        try {
            $report = $reportService->create($mushroom, $request->request->all(), 'api', $request->getClientIp());
        } catch (ReportValidationException $e) {
            return $this->json([
                'status' => 'error',
                'code' => $e->errorCode,
                'field' => $e->field,
                'message' => $e->getMessage(),
                'id' => null,
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // Opakované rovnaké hlásenie: z pohľadu appky je nahlásené, len sa neuložilo znova (id je null).
        return $this->json(['status' => 'ok', 'id' => $report?->getId()], $report ? Response::HTTP_CREATED : Response::HTTP_OK);
    }
}
