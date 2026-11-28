<?php

namespace App\Controller;

use App\Entity\MushroomReport;
use App\Repository\MushroomRepository;
use App\Service\Report\MushroomReportService;
use App\Service\Report\ReportValidationException;
use App\Service\SpamGuard;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * „Nahlásiť problém“ na detaile hríbika (modal v map/_report_modal.html.twig, public/js/mushroom-report.js).
 *
 * Ochrana proti spamu ako pri /feedback: skryté pole + podpísaná časová značka (SpamGuard)
 * a rate limiter na IP. Spam sa zahodí potichu — robot dostane rovnakú odpoveď ako človek.
 */
class MushroomReportController extends AbstractController
{
    public const HONEYPOT_FIELD = 'website';
    public const TOKEN_FIELD = 'started';

    #[Route('/{id}/nahlasit', name: 'mushroom_report', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function report(
        int $id,
        Request $request,
        MushroomRepository $mushroomRepository,
        MushroomReportService $reportService,
        SpamGuard $spamGuard,
        LoggerInterface $logger,
        TranslatorInterface $translator,
        #[Autowire(service: 'limiter.mushroom_report')]
        RateLimiterFactoryInterface $reportLimiter,
    ): JsonResponse {
        $mushroom = $mushroomRepository->find($id);
        if (!$mushroom || (!$mushroom->isPublished() && !$this->isGranted('ROLE_ADMIN'))) {
            return $this->json(['status' => 'error', 'code' => 'mushroom_not_found', 'message' => $translator->trans('report.error.mushroom_not_found')], Response::HTTP_NOT_FOUND);
        }

        if (!$reportLimiter->create($request->getClientIp() ?? 'unknown')->consume()->isAccepted()) {
            return $this->json(['status' => 'error', 'code' => 'too_many_requests', 'message' => $translator->trans('report.error.too_many_requests')], Response::HTTP_TOO_MANY_REQUESTS);
        }

        $spamReason = $spamGuard->check(
            $request->request->getString(self::TOKEN_FIELD),
            $request->request->getString(self::HONEYPOT_FIELD),
        );
        if ($spamReason !== null) {
            $logger->info('Hlásenie zahodené ako spam', ['reason' => $spamReason, 'ip' => $request->getClientIp()]);

            return $this->thanks($translator);
        }

        try {
            $reportService->create($mushroom, $request->request->all(), 'web', $request->getClientIp());
        } catch (ReportValidationException $e) {
            return $this->json([
                'status' => 'error',
                'code' => $e->errorCode,
                'field' => $e->field,
                'message' => $translator->trans($e->translationKey(), ['%max%' => MushroomReport::TEXT_MAX]),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->thanks($translator);
    }

    private function thanks(TranslatorInterface $translator): JsonResponse
    {
        return $this->json(['status' => 'ok', 'message' => $translator->trans('report.thanks')]);
    }
}
