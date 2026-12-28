<?php

namespace App\Tests\Service;

use App\Entity\Mushroom;
use App\Entity\MushroomComment;
use App\Entity\MushroomReport;
use App\Entity\Photo;
use App\Entity\User;
use App\Entity\UserBadge;
use App\Enum\BadgeType;
use App\Enum\ReportStatus;
use App\Enum\ReportType;
use App\Repository\MushroomRepository;
use App\Repository\UserBadgeRepository;
use App\Repository\UserRepository;
use App\Service\AchievementRules;
use App\Service\BadgeCalculatorService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Úspechy z AchievementRules — cez celý prepočet (BadgeCalculatorService), aby sa overilo aj udeľovanie.
 */
class AchievementRulesTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private BadgeCalculatorService $calculator;
    private MockClock $clock;

    protected function setUp(): void
    {
        self::bootKernel();
        $doctrine = static::getContainer()->get('doctrine');
        $this->em = $doctrine->getManager();

        $this->clock = new MockClock('2027-06-15 12:00:00');
        $this->calculator = new BadgeCalculatorService(
            $this->em,
            $this->em->getConnection(),
            new MushroomRepository($doctrine),
            new UserBadgeRepository($doctrine),
            new UserRepository($doctrine),
            $this->clock,
            new AchievementRules($this->em->getConnection()),
        );

        foreach ([UserBadge::class, Photo::class, MushroomReport::class, MushroomComment::class, Mushroom::class, User::class] as $class) {
            $this->em->createQuery('DELETE FROM ' . $class . ' e')->execute();
        }
        $this->createUser('a@test.sk');
        $this->createUser('b@test.sk');
    }

    // --- Počet hríbikov ---

    public function testCountTierKeepsOnlyHighest(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->createMushroom('a@test.sk', '2027-03-0' . ($i % 9 + 1) . ' 10:00');
        }
        $this->calculator->calculateAll();
        $this->assertHas('a@test.sk', BadgeType::Desiatkar);

        for ($i = 0; $i < 40; $i++) {
            $this->createMushroom('a@test.sk', '2027-04-10 10:00');
        }
        $this->calculator->calculateAll();

        $this->assertHas('a@test.sk', BadgeType::Patdesiatkar);
        $this->assertHasNot('a@test.sk', BadgeType::Desiatkar);
        $this->assertHasNot('b@test.sk', BadgeType::Desiatkar);
    }

    public function testCountTierIsNotLoweredWhenMushroomsDisappear(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->createMushroom('a@test.sk', '2027-03-01 10:00');
        }
        $this->calculator->calculateAll();
        $this->em->createQuery('UPDATE ' . Mushroom::class . ' m SET m.published = false')->execute();

        $this->calculator->calculateAll();

        $this->assertHas('a@test.sk', BadgeType::Desiatkar);
    }

    public function testEmailVariantsCountAsOnePerson(): void
    {
        // Rovnaký človek, e-mail raz s veľkými písmenami a medzerou — na produkcii (MySQL)
        // to viedlo k duplicitnému odznaku a pádu celého prepočtu.
        for ($i = 0; $i < 6; $i++) {
            $this->createMushroom('a@test.sk', '2027-03-01 10:00');
        }
        for ($i = 0; $i < 5; $i++) {
            $this->createMushroom(' A@Test.sk', ['2026-04-01', '2026-07-01', '2026-10-01', '2027-01-15', '2027-02-01'][$i] . ' 10:00');
        }

        $this->calculator->calculateAll();
        $this->calculator->calculateAll();

        $this->assertHas('a@test.sk', BadgeType::Desiatkar);
        $this->assertHas('a@test.sk', BadgeType::SezonnyZberatel);
        $this->em->clear();
        $types = array_map(fn(UserBadge $b) => $b->getType()->value, $this->em->getRepository(UserBadge::class)->findAll());
        $this->assertSame(array_unique($types), $types);
    }

    public function testUserEmailIsMatchedCaseInsensitively(): void
    {
        $this->createUser('Carol@Test.sk');
        $mushroom = $this->createMushroom('a@test.sk', '2027-03-01 10:00');
        $this->createReport($mushroom, 'carol@test.sk', ReportStatus::Resolved);

        $this->calculator->calculateAll();

        $this->assertHas('Carol@Test.sk', BadgeType::Strazca, 1.0);
    }

    // --- Oblasti ---

    public function testHorolezecNeedsFiveRanges(): void
    {
        foreach (['Tatry', 'Fatra', 'Kremnické vrchy', 'Štiavnické vrchy'] as $range) {
            $this->createMushroom('a@test.sk', '2027-03-01 10:00', range: $range);
        }
        $this->createMushroom('a@test.sk', '2027-03-01 10:00', range: 'Tatry');
        $this->calculator->calculateAll();
        $this->assertHasNot('a@test.sk', BadgeType::Horolezec);

        $this->createMushroom('a@test.sk', '2027-03-02 10:00', range: 'Vtáčnik');
        $this->calculator->calculateAll();
        $this->assertHas('a@test.sk', BadgeType::Horolezec, 5.0);
    }

    public function testKrajanNeedsAllRegionsOfOneCountry(): void
    {
        $sk = ['Bratislavský kraj', 'Trnavský kraj', 'Trenčiansky kraj', 'Nitriansky kraj', 'Žilinský kraj', 'Banskobystrický kraj', 'Prešovský kraj'];
        foreach ($sk as $region) {
            $this->createMushroom('a@test.sk', '2027-03-01 10:00', region: $region);
        }
        $this->calculator->calculateAll();
        $this->assertHasNot('a@test.sk', BadgeType::Krajan);

        $this->createMushroom('a@test.sk', '2027-03-01 10:00', region: 'Košický kraj');
        $this->calculator->calculateAll();
        $this->assertHas('a@test.sk', BadgeType::Krajan);
    }

    public function testDvojdomyNeedsSlovakAndCzechRegion(): void
    {
        $this->createMushroom('a@test.sk', '2027-03-01 10:00', region: 'Žilinský kraj');
        $this->createMushroom('b@test.sk', '2027-03-01 10:00', region: 'Žilinský kraj');
        $this->createMushroom('b@test.sk', '2027-03-01 10:00', region: 'Zlínský kraj');

        $this->calculator->calculateAll();

        $this->assertHasNot('a@test.sk', BadgeType::Dvojdomy);
        $this->assertHas('b@test.sk', BadgeType::Dvojdomy);
    }

    public function testPriekopnikIsFirstInRangeOrDistrict(): void
    {
        $first = $this->createMushroom('a@test.sk', '2027-01-10 10:00', range: 'Tatry', district: 'Poprad');
        $this->createMushroom('b@test.sk', '2027-02-10 10:00', range: 'Tatry', district: 'Poprad');
        $this->createMushroom('b@test.sk', '2027-02-11 10:00', range: 'Tatry', district: 'Kežmarok');

        $this->calculator->calculateAll();

        $this->assertHas('a@test.sk', BadgeType::Priekopnik, 2.0);
        $this->assertSame($first->getId(), $this->findBadge('a@test.sk', BadgeType::Priekopnik)->getEvidenceMushroom()?->getId());
        $this->assertHas('b@test.sk', BadgeType::Priekopnik, 1.0);
    }

    // --- Čas ---

    public function testZimnyTuristaAndRanneVtaca(): void
    {
        foreach (['2027-01-05', '2027-01-20', '2027-02-01', '2027-02-14'] as $day) {
            $this->createMushroom('a@test.sk', $day . ' 10:00');
        }
        $this->createMushroom('a@test.sk', '2027-03-01 06:00'); // marec, 6:00 už nie je skoro ráno
        $this->calculator->calculateAll();
        $this->assertHasNot('a@test.sk', BadgeType::ZimnyTurista);
        $this->assertHasNot('a@test.sk', BadgeType::RanneVtaca);

        $this->createMushroom('a@test.sk', '2026-02-28 05:30');
        $this->calculator->calculateAll();
        $this->assertHas('a@test.sk', BadgeType::ZimnyTurista);
        $this->assertHas('a@test.sk', BadgeType::RanneVtaca);
    }

    public function testSilvesterAndHolidaysCountCommentsInLocalTime(): void
    {
        $mushroom = $this->createMushroom('a@test.sk', '2026-06-01 10:00');
        $this->createComment($mushroom, 'b@test.sk', '2026-12-31 23:50');
        // Veľkonočný pondelok 2027 = 29. marca.
        $this->createComment($mushroom, 'a@test.sk', '2027-03-29 08:00');

        $this->calculator->calculateAll();

        $this->assertHas('b@test.sk', BadgeType::Silvestrovsky);
        $this->assertHasNot('b@test.sk', BadgeType::Novorocnik2027);
        $this->assertHas('a@test.sk', BadgeType::Sviatocny);
        $this->assertHasNot('a@test.sk', BadgeType::Silvestrovsky);
    }

    public function testChristmasCounts(): void
    {
        $this->createMushroom('a@test.sk', '2026-12-26 10:00');
        $this->createMushroom('b@test.sk', '2026-12-27 10:00');

        $this->calculator->calculateAll();

        $this->assertHas('a@test.sk', BadgeType::Sviatocny);
        $this->assertHasNot('b@test.sk', BadgeType::Sviatocny);
    }

    // --- Komunita ---

    public function testOzivovacNeedsYearOfSilence(): void
    {
        $old = $this->createMushroom('a@test.sk', '2025-01-01 10:00');
        $this->createComment($old, 'a@test.sk', '2025-06-01 10:00');
        $this->createComment($old, 'b@test.sk', '2026-05-01 10:00'); // len 11 mesiacov od komentára
        $this->calculator->calculateAll();
        $this->assertHasNot('b@test.sk', BadgeType::Ozivovac);

        $this->createComment($old, 'a@test.sk', '2027-06-01 10:00');
        $this->calculator->calculateAll();
        $this->assertHas('a@test.sk', BadgeType::Ozivovac);
    }

    public function testStrazcaNeedsResolvedReport(): void
    {
        $mushroom = $this->createMushroom('a@test.sk', '2027-03-01 10:00');
        $this->createReport($mushroom, 'b@test.sk', ReportStatus::New);
        $this->createReport($mushroom, 'a@test.sk', ReportStatus::Rejected);
        $this->calculator->calculateAll();
        $this->assertHasNot('b@test.sk', BadgeType::Strazca);

        $this->createReport($mushroom, 'b@test.sk', ReportStatus::Resolved);
        $this->calculator->calculateAll();
        $this->assertHas('b@test.sk', BadgeType::Strazca, 1.0);
        $this->assertHasNot('a@test.sk', BadgeType::Strazca);
    }

    // --- Hríbkar roka ---

    public function testHribkarRokaOnlyForFinishedYearAndTieGoesToEarlier(): void
    {
        // 2026: obaja po 2, B dosiahol 2 skôr. 2027 ešte beží.
        $this->createMushroom('a@test.sk', '2026-01-10 10:00');
        $this->createMushroom('a@test.sk', '2026-11-10 10:00');
        $this->createMushroom('b@test.sk', '2026-02-10 10:00');
        $this->createMushroom('b@test.sk', '2026-03-10 10:00');
        $this->createMushroom('a@test.sk', '2027-01-10 10:00');

        $this->calculator->calculateAll();

        $this->assertHas('b@test.sk', BadgeType::HribkarRoka2026, 2.0);
        $this->assertHasNot('a@test.sk', BadgeType::HribkarRoka2026);
        $this->assertNull($this->findAnyBadge(BadgeType::HribkarRoka2027));

        // Neskoršie zmeny v uzavretom roku už víťaza nemenia.
        $this->createMushroom('a@test.sk', '2026-12-01 10:00');
        $this->calculator->calculateAll();
        $this->assertHas('b@test.sk', BadgeType::HribkarRoka2026);
        $this->assertHasNot('a@test.sk', BadgeType::HribkarRoka2026);
    }

    public function testRulesIgnoreUnpublishedAndAnonymous(): void
    {
        $this->createMushroom('a@test.sk', '2026-12-31 10:00', published: false);
        $this->createMushroom('', '2026-12-31 10:00');

        $this->calculator->calculateAll();

        $this->assertSame([], $this->em->getRepository(UserBadge::class)->findAll());
    }

    // --- Pomocné metódy ---

    private function createUser(string $email): void
    {
        $this->em->persist((new User())->setEmail($email)->setPassword('disabled'));
        $this->em->flush();
    }

    /** $localTime = slovenský čas. */
    private function createMushroom(
        string $email,
        string $localTime,
        ?string $range = null,
        ?string $district = null,
        ?string $region = null,
        bool $published = true,
    ): Mushroom {
        $mushroom = (new Mushroom())
            ->setTitle('Hríbik ' . uniqid())
            ->setName('Tester')
            ->setEmail($email)
            ->setLatitude(48.1486)
            ->setLongitude(17.1077)
            ->setPublished($published)
            ->setCreatedAt($this->serverTime($localTime));
        $mushroom->setAddress(null, $district, $region);
        $mushroom->setMountainRange($range, $range, $range === null ? null : 0);

        $this->em->persist($mushroom);
        $this->em->flush();

        return $mushroom;
    }

    private function createComment(Mushroom $mushroom, string $email, string $localTime): void
    {
        $comment = (new MushroomComment())
            ->setName('Tester')
            ->setEmail($email)
            ->setDescription('Komentár')
            ->setPublished(true)
            ->setMushroom($this->em->getReference(Mushroom::class, $mushroom->getId()))
            ->setCreatedAt($this->serverTime($localTime));

        $this->em->persist($comment);
        $this->em->flush();
    }

    private function createReport(Mushroom $mushroom, string $email, ReportStatus $status): void
    {
        $report = (new MushroomReport($this->em->getReference(Mushroom::class, $mushroom->getId()), ReportType::Damaged))
            ->setEmail($email)
            ->setStatus($status);

        $this->em->persist($report);
        $this->em->flush();
    }

    private function serverTime(string $localTime): \DateTime
    {
        $local = new \DateTimeImmutable($localTime, new \DateTimeZone(AchievementRules::LOCAL_TIMEZONE));

        return new \DateTime($local->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s'));
    }

    private function findBadge(string $email, BadgeType $type): ?UserBadge
    {
        $this->em->clear();
        $user = $this->em->getRepository(User::class)->findOneBy(['email' => $email]);

        return $this->em->getRepository(UserBadge::class)->findOneBy(['user' => $user, 'type' => $type]);
    }

    private function findAnyBadge(BadgeType $type): ?UserBadge
    {
        $this->em->clear();

        return $this->em->getRepository(UserBadge::class)->findOneBy(['type' => $type]);
    }

    private function assertHas(string $email, BadgeType $type, ?float $value = null): void
    {
        $badge = $this->findBadge($email, $type);
        $this->assertNotNull($badge, sprintf('%s nemá odznak %s.', $email, $type->value));
        if ($value !== null) {
            $this->assertEqualsWithDelta($value, $badge->getValue(), 0.0001);
        }
    }

    private function assertHasNot(string $email, BadgeType $type): void
    {
        $this->assertNull($this->findBadge($email, $type), sprintf('%s nemá mať odznak %s.', $email, $type->value));
    }
}
