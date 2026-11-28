<?php

namespace App\Tests\Api;

use App\Entity\Mushroom;
use App\Entity\MushroomReport;
use App\Enum\ReportType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Hlásenia pre mobilnú appku — docs/api/reports.md.
 */
class MushroomReportApiTest extends WebTestCase
{
    private const VALID_KEY = 'test-ios-key';

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        static::getContainer()->get('cache.rate_limiter')->clear();
        $this->em = static::getContainer()->get('doctrine')->getManager();
        $this->em->createQuery('DELETE FROM App\Entity\MushroomReport r')->execute();
    }

    public function testReportTypesListEveryTypeWithoutApiKey(): void
    {
        $this->client->request('GET', '/api/report-types?lang=cs');

        $this->assertResponseIsSuccessful();
        $data = $this->json();
        $this->assertSame(array_map(fn (ReportType $t) => $t->value, ReportType::cases()), array_column($data, 'type'));

        $other = $data[array_search('other', array_column($data, 'type'), true)];
        $this->assertSame('Jiné', $other['label']);
        $this->assertNotEmpty($other['help']);
        $this->assertTrue($other['requires_text']);
        $this->assertFalse($other['needs_duplicate_target']);
    }

    public function testReportTypesFallBackToSlovak(): void
    {
        foreach (['en', 'xx', ''] as $lang) {
            $this->client->request('GET', '/api/report-types?lang=' . $lang);
            $this->assertResponseIsSuccessful();
            $this->assertSame('Iné', $this->json()[array_search('other', array_column($this->json(), 'type'), true)]['label'], "lang=$lang");
        }
    }

    public function testCreateRequiresApiKey(): void
    {
        $mushroom = $this->mushroom(48.0, 28.0);

        $this->client->request('POST', '/api/mushrooms/' . $mushroom->getId() . '/reports', ['type' => 'destroyed']);

        $this->assertResponseStatusCodeSame(401);
    }

    public function testCreateReport(): void
    {
        $mushroom = $this->mushroom(48.1, 28.1);

        $this->post($mushroom->getId(), ['type' => 'damaged', 'text' => 'Chýba tabuľka na Ďumbier.', 'email' => 'turista@example.com']);

        $this->assertResponseStatusCodeSame(201);
        $data = $this->json();
        $this->assertSame('ok', $data['status']);
        $this->assertIsInt($data['id']);

        $report = $this->em->getRepository(MushroomReport::class)->find($data['id']);
        $this->assertSame(ReportType::Damaged, $report->getType());
        $this->assertSame('api', $report->getSource());
        $this->assertSame('turista@example.com', $report->getEmail());
        $this->assertEmailCount(1);
    }

    public function testRepeatedReportReturnsOkWithoutId(): void
    {
        $mushroom = $this->mushroom(48.2, 28.2);

        $this->post($mushroom->getId(), ['type' => 'destroyed']);
        $this->assertResponseStatusCodeSame(201);

        $this->post($mushroom->getId(), ['type' => 'destroyed']);
        $this->assertResponseStatusCodeSame(200);
        $this->assertSame(['status' => 'ok', 'id' => null], $this->json());
    }

    public function testValidationErrorsHaveCodeAndField(): void
    {
        $mushroom = $this->mushroom(48.3, 28.3);

        foreach ([
            [['type' => 'nope'], 'invalid_report_type', 'type'],
            [[], 'invalid_report_type', 'type'],
            [['type' => 'other'], 'text_required', 'text'],
            [['type' => 'damaged', 'text' => str_repeat('a', MushroomReport::TEXT_MAX + 1)], 'text_too_long', 'text'],
            [['type' => 'damaged', 'email' => 'x@'], 'invalid_email', 'email'],
            [['type' => 'duplicate'], 'duplicate_target_required', 'duplicate_of'],
            [['type' => 'duplicate', 'duplicate_of' => 'abc'], 'invalid_duplicate_target', 'duplicate_of'],
        ] as [$body, $code, $field]) {
            $this->post($mushroom->getId(), $body);
            $this->assertResponseStatusCodeSame(422, $code);
            $this->assertSame(['status' => 'error', 'code' => $code, 'field' => $field], array_intersect_key($this->json(), array_flip(['status', 'code', 'field'])));
            $this->assertArrayHasKey('id', $this->json());
        }
    }

    public function testUnknownOrUnpublishedMushroomReturns404(): void
    {
        $unpublished = $this->mushroom(48.4, 28.4, published: false);

        foreach ([999999, $unpublished->getId()] as $id) {
            $this->post($id, ['type' => 'destroyed']);
            $this->assertResponseStatusCodeSame(404);
            $this->assertSame('mushroom_not_found', $this->json()['code']);
        }
    }

    private function mushroom(float $lat, float $lng, bool $published = true): Mushroom
    {
        $mushroom = (new Mushroom())->setTitle('API hlásenie')->setName('Tester')->setLatitude($lat)->setLongitude($lng)->setPublished($published);
        $this->em->persist($mushroom);
        $this->em->flush();

        return $mushroom;
    }

    private function post(int $id, array $body): void
    {
        $this->client->request('POST', '/api/mushrooms/' . $id . '/reports', $body, [], ['HTTP_API-KEY' => self::VALID_KEY]);
    }

    private function json(): array
    {
        return json_decode((string) $this->client->getResponse()->getContent(), true);
    }
}
