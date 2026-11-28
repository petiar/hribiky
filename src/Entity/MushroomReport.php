<?php

namespace App\Entity;

use App\Enum\ReportStatus;
use App\Enum\ReportType;
use App\Repository\MushroomReportRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Hlásenie problému s hríbikom (zničený, duplicita, zlá poloha…) od návštevníka webu alebo appky.
 * Vzniká cez MushroomReportService, spracúva ho administrátor (EasyAdmin → Hlásenia).
 */
#[ORM\Entity(repositoryClass: MushroomReportRepository::class)]
#[ORM\Table(name: 'mushroom_report')]
#[ORM\Index(name: 'idx_mushroom_report_status', columns: ['status'])]
#[ORM\Index(name: 'idx_mushroom_report_dedup', columns: ['mushroom_id', 'ip_hash', 'created_at'])]
class MushroomReport
{
    public const TEXT_MAX = 2000;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Mushroom::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Mushroom $mushroom;

    #[ORM\Column(length: 32, enumType: ReportType::class)]
    private ReportType $type;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $text = null;

    /** Pri duplicite: pôvodný hríbik, ktorého je tento duplicitou. */
    #[ORM\ManyToOne(targetEntity: Mushroom::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Mushroom $duplicateOf = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $email = null;

    #[ORM\Column(length: 16, enumType: ReportStatus::class)]
    private ReportStatus $status = ReportStatus::New;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $adminNote = null;

    /** web | api */
    #[ORM\Column(length: 16)]
    private string $source = 'web';

    /** HMAC IP adresy — len na zahodenie opakovaného hlásenia, samotnú IP neukladáme (je v AccessLog). */
    #[ORM\Column(length: 64, nullable: true)]
    private ?string $ipHash = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $resolvedAt = null;

    public function __construct(Mushroom $mushroom, ReportType $type)
    {
        $this->mushroom = $mushroom;
        $this->type = $type;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }

    public function getMushroom(): Mushroom { return $this->mushroom; }

    public function getType(): ReportType { return $this->type; }

    public function setType(ReportType $type): self { $this->type = $type; return $this; }

    public function getText(): ?string { return $this->text; }

    public function setText(?string $text): self { $this->text = $text; return $this; }

    public function getDuplicateOf(): ?Mushroom { return $this->duplicateOf; }

    public function setDuplicateOf(?Mushroom $duplicateOf): self { $this->duplicateOf = $duplicateOf; return $this; }

    public function getEmail(): ?string { return $this->email; }

    public function setEmail(?string $email): self { $this->email = $email; return $this; }

    public function getStatus(): ReportStatus { return $this->status; }

    /** Pri vyriešení/zamietnutí nastaví čas spracovania, pri návrate na „nové“ ho zruší. */
    public function setStatus(ReportStatus $status): self
    {
        if ($status !== $this->status) {
            $this->resolvedAt = $status === ReportStatus::New ? null : new \DateTimeImmutable();
        }
        $this->status = $status;

        return $this;
    }

    public function getAdminNote(): ?string { return $this->adminNote; }

    public function setAdminNote(?string $adminNote): self { $this->adminNote = $adminNote; return $this; }

    public function getSource(): string { return $this->source; }

    public function setSource(string $source): self { $this->source = $source; return $this; }

    public function getIpHash(): ?string { return $this->ipHash; }

    public function setIpHash(?string $ipHash): self { $this->ipHash = $ipHash; return $this; }

    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }

    public function setCreatedAt(\DateTimeImmutable $createdAt): self { $this->createdAt = $createdAt; return $this; }

    public function getResolvedAt(): ?\DateTimeImmutable { return $this->resolvedAt; }

    public function __toString(): string
    {
        return sprintf('#%d %s', $this->id ?? 0, $this->type->value);
    }
}
