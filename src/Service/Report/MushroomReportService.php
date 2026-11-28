<?php

namespace App\Service\Report;

use App\Entity\Mushroom;
use App\Entity\MushroomReport;
use App\Enum\ReportType;
use App\Repository\MushroomReportRepository;
use App\Repository\MushroomRepository;
use App\Service\ApiInput;
use App\Service\MailService;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Vytvorenie hlásenia problému s hríbikom — spoločné pre web (MushroomReportController)
 * aj API (MushroomReportApiController), aby obe miesta mali rovnakú validáciu.
 */
final class MushroomReportService
{
    /** To isté hlásenie (hríbik + typ + IP) sa za tento čas uloží len raz. */
    public const DEDUP_HOURS = 24;
    /** Kandidáti na pôvodný hríbik pri duplicite: schválené hríbiky do tejto vzdialenosti. */
    public const DUPLICATE_RADIUS_METERS = 2000;
    public const DUPLICATE_CANDIDATES = 10;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly MushroomRepository $mushroomRepository,
        private readonly MushroomReportRepository $reportRepository,
        private readonly MailService $mailService,
        private readonly ClockInterface $clock,
        #[Autowire('%kernel.secret%')]
        private readonly string $secret,
    ) {
    }

    /**
     * @return list<array{mushroom: Mushroom, distance: int}>
     */
    public function duplicateCandidates(Mushroom $mushroom): array
    {
        return $this->mushroomRepository->findNeighbours($mushroom, self::DUPLICATE_CANDIDATES, self::DUPLICATE_RADIUS_METERS);
    }

    /**
     * @param array{type?: mixed, text?: mixed, duplicate_of?: mixed, email?: mixed} $input
     *
     * @return MushroomReport|null null = rovnaké hlásenie z tejto IP už je (nič sa neuložilo, odosielateľovi
     *                             to nehovoríme — z jeho pohľadu je nahlásené)
     *
     * @throws ReportValidationException
     */
    public function create(Mushroom $mushroom, array $input, string $source, ?string $clientIp): ?MushroomReport
    {
        $type = is_string($input['type'] ?? null) ? ReportType::tryFrom(trim($input['type'])) : null;
        if ($type === null) {
            throw new ReportValidationException('invalid_report_type', 'type', sprintf(
                'Invalid field: type (must be one of: %s).',
                implode(', ', array_map(fn (ReportType $t) => $t->value, ReportType::cases())),
            ));
        }

        $text = trim(is_scalar($input['text'] ?? null) ? (string) $input['text'] : '');
        if (mb_strlen($text) > MushroomReport::TEXT_MAX) {
            throw new ReportValidationException('text_too_long', 'text', sprintf('Text is too long (max %d characters).', MushroomReport::TEXT_MAX));
        }

        $email = trim(is_scalar($input['email'] ?? null) ? (string) $input['email'] : '');
        if ($email !== '' && (mb_strlen($email) > 255 || filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
            throw new ReportValidationException('invalid_email', 'email', 'Invalid field: email.');
        }

        $duplicateOf = null;
        if ($type->needsDuplicateTarget()) {
            $rawTarget = $input['duplicate_of'] ?? null;
            if ($rawTarget !== null && $rawTarget !== '') {
                $targetId = ApiInput::id($rawTarget);
                $duplicateOf = $targetId ? $this->mushroomRepository->find($targetId) : null;
                if (!$duplicateOf || !$duplicateOf->isPublished() || $duplicateOf->getId() === $mushroom->getId()) {
                    throw new ReportValidationException('invalid_duplicate_target', 'duplicate_of', 'Invalid field: duplicate_of (must be another published mushroom).');
                }
            } elseif ($text === '') {
                // Pôvodný hríbik nie je v ponuke (je ďalej) — aspoň slovami, ktorý to je.
                throw new ReportValidationException('duplicate_target_required', 'duplicate_of', 'Field duplicate_of or text is required for a duplicate report.');
            }
        }

        if ($type->requiresText() && $text === '') {
            throw new ReportValidationException('text_required', 'text', sprintf('Field text is required for report type "%s".', $type->value));
        }

        $now = \DateTimeImmutable::createFromInterface($this->clock->now());
        $ipHash = $clientIp ? hash_hmac('sha256', 'report-ip|' . $clientIp, $this->secret) : null;
        if ($ipHash && $this->reportRepository->existsSimilar($mushroom, $type, $ipHash, $now->modify(sprintf('-%d hours', self::DEDUP_HOURS)))) {
            return null;
        }

        $report = (new MushroomReport($mushroom, $type))
            ->setText($text !== '' ? $text : null)
            ->setDuplicateOf($duplicateOf)
            ->setEmail($email !== '' ? $email : null)
            ->setSource($source)
            ->setIpHash($ipHash)
            ->setCreatedAt($now);

        $this->em->persist($report);
        $this->em->flush();

        $this->mailService->sendMushroomReportAdmin($report);

        return $report;
    }
}
