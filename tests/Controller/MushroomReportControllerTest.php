<?php

namespace App\Tests\Controller;

use App\Entity\Mushroom;
use App\Entity\MushroomReport;
use App\Enum\ReportType;
use App\Service\SpamGuard;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * „Nahlásiť problém“ na detaile hríbika (MushroomReportController + MushroomReportService).
 */
class MushroomReportControllerTest extends WebTestCase
{
    use ClockSensitiveTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private MockClock $clock;

    protected function setUp(): void
    {
        $this->clock = static::mockTime('2026-11-28 12:00:00');
        $this->client = static::createClient();
        static::getContainer()->get('cache.rate_limiter')->clear();
        $this->em = static::getContainer()->get('doctrine')->getManager();
        $this->em->createQuery('DELETE FROM App\Entity\MushroomReport r')->execute();
    }

    public function testDetailShowsReportButtonAndAllTypes(): void
    {
        // Neďaleko (≈ 300 m) je iný hríbik — ponúkne sa ako pôvodný pri duplicite.
        $mushroom = $this->mushroom('Hlásený hríbik', 46.1000, 26.1000);
        $nearby = $this->mushroom('Susedný hríbik', 46.1027, 26.1000);

        $crawler = $this->client->request('GET', '/' . $mushroom->getId());

        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $crawler->filter('button[data-bs-target="#reportModal"]'));
        $this->assertSame('/' . $mushroom->getId() . '/nahlasit', $crawler->filter('#reportForm')->attr('action'));
        $this->assertCount(count(ReportType::cases()), $crawler->filter('#reportForm input[name="type"]'));
        $this->assertCount(1, $crawler->filter('#reportForm input[name="type"][value="duplicate"][data-needs-duplicate="1"]'));
        $this->assertCount(1, $crawler->filter('#reportForm input[name="type"][value="other"][data-requires-text="1"]'));
        $this->assertCount(1, $crawler->filter('#reportDuplicateOf option[value="' . $nearby->getId() . '"]'));
        $this->assertCount(1, $crawler->filter('#reportForm .hp-field input[name="website"][tabindex="-1"]'));
        $this->assertMatchesRegularExpression('/^\d+\.[0-9a-f]{64}$/', $crawler->filter('#reportForm input[name="started"]')->attr('value'));
    }

    public function testHumanReportIsSavedAndAdminNotified(): void
    {
        $mushroom = $this->mushroom('Zničený hríbik', 46.2, 26.2);

        $this->report($mushroom, ['type' => 'destroyed', 'text' => 'Vyvrátený po víchrici.', 'email' => 'jana@example.com']);

        $this->assertResponseIsSuccessful();
        $this->assertSame('ok', $this->json()['status']);
        $this->assertStringContainsString('Ďakujeme', $this->json()['message']);
        $this->assertEmailCount(1);

        $reports = $this->reports($mushroom);
        $this->assertCount(1, $reports);
        $this->assertSame(ReportType::Destroyed, $reports[0]->getType());
        $this->assertSame('Vyvrátený po víchrici.', $reports[0]->getText());
        $this->assertSame('jana@example.com', $reports[0]->getEmail());
        $this->assertSame('web', $reports[0]->getSource());
    }

    public function testEmailAndTextAreOptionalForDamaged(): void
    {
        $mushroom = $this->mushroom('Poškodený hríbik', 46.3, 26.3);

        $this->report($mushroom, ['type' => 'damaged']);

        $this->assertResponseIsSuccessful();
        $report = $this->reports($mushroom)[0];
        $this->assertNull($report->getText());
        $this->assertNull($report->getEmail());
    }

    public function testTypeRequiringTextIsRejectedWithoutText(): void
    {
        $mushroom = $this->mushroom('Hríbik so zlou polohou', 46.4, 26.4);

        $this->report($mushroom, ['type' => 'wrong_location', 'text' => '   ']);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSame('text_required', $this->json()['code']);
        $this->assertSame('text', $this->json()['field']);
        $this->assertSame([], $this->reports($mushroom));
    }

    public function testUnknownTypeIsRejected(): void
    {
        $mushroom = $this->mushroom('Hríbik s neznámym typom', 46.5, 26.5);

        $this->report($mushroom, ['type' => 'hacked']);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSame('invalid_report_type', $this->json()['code']);
    }

    public function testInvalidEmailIsRejected(): void
    {
        $mushroom = $this->mushroom('Hríbik s chybným e-mailom', 46.55, 26.55);

        $this->report($mushroom, ['type' => 'damaged', 'email' => 'nie-je-email']);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSame('invalid_email', $this->json()['code']);
    }

    public function testDuplicateStoresOriginalMushroom(): void
    {
        $original = $this->mushroom('Pôvodný', 46.6, 26.6);
        $duplicate = $this->mushroom('Duplicita', 46.6005, 26.6);

        $this->report($duplicate, ['type' => 'duplicate', 'duplicate_of' => (string) $original->getId()]);

        $this->assertResponseIsSuccessful();
        $this->assertSame($original->getId(), $this->reports($duplicate)[0]->getDuplicateOf()?->getId());
    }

    public function testDuplicateNeedsOriginalOrText(): void
    {
        $mushroom = $this->mushroom('Duplicita bez pôvodného', 46.7, 26.7);

        $this->report($mushroom, ['type' => 'duplicate', 'duplicate_of' => '']);
        $this->assertResponseStatusCodeSame(422);
        $this->assertSame('duplicate_target_required', $this->json()['code']);

        // Sám seba ako pôvodný
        $this->report($mushroom, ['type' => 'duplicate', 'duplicate_of' => (string) $mushroom->getId()]);
        $this->assertResponseStatusCodeSame(422);
        $this->assertSame('invalid_duplicate_target', $this->json()['code']);

        // Pôvodný je ďalej, opísaný slovami
        $this->report($mushroom, ['type' => 'duplicate', 'duplicate_of' => '', 'text' => 'Je to ten istý ako pod Chopkom.']);
        $this->assertResponseIsSuccessful();
        $this->assertNull($this->reports($mushroom)[0]->getDuplicateOf());
    }

    public function testDuplicateTargetIsIgnoredForOtherTypes(): void
    {
        $mushroom = $this->mushroom('Hríbik s cieľom navyše', 46.75, 26.75);

        $this->report($mushroom, ['type' => 'damaged', 'duplicate_of' => '999999']);

        $this->assertResponseIsSuccessful();
        $this->assertNull($this->reports($mushroom)[0]->getDuplicateOf());
    }

    public function testSameReportFromSameIpIsStoredOnlyOncePerDay(): void
    {
        $mushroom = $this->mushroom('Opakovane hlásený', 46.8, 26.8);

        $this->report($mushroom, ['type' => 'destroyed']);
        $this->report($mushroom, ['type' => 'destroyed']);
        $this->assertResponseIsSuccessful('Druhé hlásenie dostane rovnakú odpoveď…');
        $this->assertCount(1, $this->reports($mushroom), '…ale neuloží sa.');

        // Iný typ sa uloží
        $this->report($mushroom, ['type' => 'damaged']);
        $this->assertCount(2, $this->reports($mushroom));

        // Po 24 hodinách sa to isté hlásenie uloží znova
        $this->clock->sleep(25 * 3600);
        $this->report($mushroom, ['type' => 'destroyed']);
        $this->assertCount(3, $this->reports($mushroom));
    }

    public function testHoneypotAndTooFastSubmissionAreSilentlyDropped(): void
    {
        $mushroom = $this->mushroom('Hríbik so spamom', 46.9, 26.9);

        $this->report($mushroom, ['type' => 'other', 'text' => 'Buy pills', 'website' => 'https://spam.example']);
        $this->assertResponseIsSuccessful();
        $this->assertSame('ok', $this->json()['status']);

        $this->report($mushroom, ['type' => 'other', 'text' => 'Rýchlo'], waitSeconds: SpamGuard::MIN_SECONDS - 1);
        $this->assertResponseIsSuccessful();

        $this->assertSame([], $this->reports($mushroom));
        $this->assertEmailCount(0);
    }

    public function testRateLimitPerIp(): void
    {
        $mushroom = $this->mushroom('Hríbik s limitom', 47.0, 27.0);

        // Rôzne texty pri „other“ — dedup podľa typu by ich inak zahodil, limit ich však ráta všetky.
        for ($i = 1; $i <= 10; $i++) {
            $this->report($mushroom, ['type' => 'other', 'text' => "Hlásenie $i"]);
            $this->assertResponseIsSuccessful("Hlásenie $i malo prejsť");
        }

        $this->report($mushroom, ['type' => 'other', 'text' => 'Jedenáste']);
        $this->assertResponseStatusCodeSame(429);
        $this->assertSame('too_many_requests', $this->json()['code']);
    }

    public function testUnpublishedMushroomCannotBeReported(): void
    {
        $mushroom = $this->mushroom('Neschválený', 47.1, 27.1, published: false);

        $this->report($mushroom, ['type' => 'destroyed']);

        $this->assertResponseStatusCodeSame(404);
        $this->assertSame([], $this->reports($mushroom));
    }

    // --- Pomocné metódy ---

    private function mushroom(string $title, float $lat, float $lng, bool $published = true): Mushroom
    {
        $mushroom = (new Mushroom())->setTitle($title)->setName('Tester')->setLatitude($lat)->setLongitude($lng)->setPublished($published);
        $this->em->persist($mushroom);
        $this->em->flush();

        return $mushroom;
    }

    private function report(Mushroom $mushroom, array $values, int $waitSeconds = 10): void
    {
        $token = static::getContainer()->get(SpamGuard::class)->issueToken();
        $this->clock->sleep($waitSeconds);
        $this->client->request('POST', '/' . $mushroom->getId() . '/nahlasit', $values + ['started' => $token, 'website' => '']);
    }

    private function json(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true);
    }

    /** @return MushroomReport[] */
    private function reports(Mushroom $mushroom): array
    {
        $this->em->clear();

        return $this->em->getRepository(MushroomReport::class)->findBy(['mushroom' => $mushroom->getId()], ['id' => 'ASC']);
    }
}
