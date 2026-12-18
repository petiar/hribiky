<?php

namespace App\Tests\Controller;

use App\Controller\AppLinksController;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Routing\RouterInterface;

class AppLinksControllerTest extends WebTestCase
{
    /** Routy, ktoré má otvárať appka (hribiky_react/app/+native-intent.tsx). */
    private const APP_ROUTES = ['app_home', 'mushroom_detail', 'app_leaderboard'];

    public function testAppleAppSiteAssociation(): void
    {
        $client = static::createClient();
        $client->request('GET', '/.well-known/apple-app-site-association');

        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Type', 'application/json');
        $data = json_decode($client->getResponse()->getContent(), true);
        $details = $data['applinks']['details'][0];
        $this->assertSame(['A52VVRMSFD.sk.hribiky.app'], $details['appIDs']);
        $this->assertSame(['/' => '/api/*', 'exclude' => true], $details['components'][0]);
    }

    public function testAssetLinksServesConfiguredFingerprint(): void
    {
        $client = static::createClient();
        $client->request('GET', '/.well-known/assetlinks.json');

        $this->assertResponseIsSuccessful();
        $data = json_decode($client->getResponse()->getContent(), true);
        $this->assertSame('sk.hribiky.app', $data[0]['target']['package_name']);
        foreach ($data[0]['target']['sha256_cert_fingerprints'] as $fp) {
            $this->assertMatchesRegularExpression('/^([0-9A-F]{2}:){31}[0-9A-F]{2}$/', $fp);
        }
    }

    public function testAssetLinksEmptyWithoutFingerprint(): void
    {
        $this->assertSame('[]', (new AppLinksController([]))->android()->getContent());
    }

    public function testAssetLinksWithFingerprint(): void
    {
        $response = (new AppLinksController(['AA:BB']))->android();
        $data = json_decode($response->getContent(), true);

        $this->assertSame('sk.hribiky.app', $data[0]['target']['package_name']);
        $this->assertSame(['AA:BB'], $data[0]['target']['sha256_cert_fingerprints']);
        $this->assertSame(['delegate_permission/common.handle_all_urls'], $data[0]['relation']);
    }

    /**
     * Každá routa webu: appka smie zachytiť len APP_ROUTES. Ak tento test zlyhá po pridaní novej
     * krátkej routy, pridaj ju do AppLinksController::IOS_EXCLUDE.
     */
    public function testIosPatternsMatchOnlyAppRoutes(): void
    {
        self::bootKernel();
        $routes = static::getContainer()->get(RouterInterface::class)->getRouteCollection();

        foreach ($routes as $name => $route) {
            $path = preg_replace_callback('/\{(\w+)\}/', function ($m) use ($route) {
                $req = $route->getRequirement($m[1]);
                return $req === '\d+' ? '205' : 'nieco-' . $m[1];
            }, $route->getPath());

            $this->assertSame(
                in_array($name, self::APP_ROUTES, true),
                $this->opensApp($path),
                sprintf('Routa %s (%s)', $name, $path),
            );
        }

        $this->assertTrue($this->opensApp('/1'));
        $this->assertTrue($this->opensApp('/123456'));
        $this->assertFalse($this->opensApp('/blog/205'));
        $this->assertFalse($this->opensApp('/205/nahlasit'));
    }

    /** Vyhodnotenie „components“ ako iOS: prvý zhodný vzor rozhoduje. */
    private function opensApp(string $path): bool
    {
        $rules = [
            ...array_map(fn ($p) => [$p, false], AppLinksController::IOS_EXCLUDE),
            ...array_map(fn ($p) => [$p, true], AppLinksController::IOS_INCLUDE),
        ];
        foreach ($rules as [$pattern, $include]) {
            $regex = '#^' . strtr(preg_quote($pattern, '#'), ['\?' => '.', '\*' => '.*']) . '$#';
            if (preg_match($regex, $path)) {
                return $include;
            }
        }

        return false;
    }
}
