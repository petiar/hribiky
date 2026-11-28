<?php

namespace App\Repository;

use App\Entity\Mushroom;
use App\Entity\MushroomReport;
use App\Enum\ReportStatus;
use App\Enum\ReportType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<MushroomReport>
 */
class MushroomReportRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MushroomReport::class);
    }

    /** To isté hlásenie (hríbik + typ + IP) od daného času — na zahodenie opakovaného odoslania. */
    public function existsSimilar(Mushroom $mushroom, ReportType $type, string $ipHash, \DateTimeImmutable $since): bool
    {
        return (bool) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->where('r.mushroom = :mushroom')->setParameter('mushroom', $mushroom)
            ->andWhere('r.type = :type')->setParameter('type', $type->value)
            ->andWhere('r.ipHash = :ip')->setParameter('ip', $ipHash)
            ->andWhere('r.createdAt >= :since')->setParameter('since', $since)
            ->getQuery()->getSingleScalarResult();
    }

    public function countNew(): int
    {
        return (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->where('r.status = :status')->setParameter('status', ReportStatus::New->value)
            ->getQuery()->getSingleScalarResult();
    }
}
