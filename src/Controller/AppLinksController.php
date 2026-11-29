<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Universal Links (iOS) a App Links (Android): odkaz na hribiky.sk / hribiky.cz otvorí
 * rovno mobilnú appku (hribiky_react), ak je nainštalovaná, inak web.
 *
 * Appka otvára len úvod, detail hríbika (/{id}) a leaderboard – zvyšok (blog, pohoria…)
 * ostáva na webe. Preklad ciest na obrazovky appky: hribiky_react/app/+native-intent.tsx.
 * AppLinksControllerTest kontroluje, že vzory nezachytia žiadnu inú routu webu.
 */
class AppLinksController extends AbstractController
{
    public const IOS_TEAM_ID = 'A52VVRMSFD';
    public const APP_ID = 'sk.hribiky.app'; // iOS bundle ID aj Android package

    /**
     * Vzory ciest pre iOS (apple-app-site-association, „components“). Vyhodnocujú sa v poradí,
     * prvý zhodný vyhráva. „?“ = jeden znak, „*“ = ľubovoľne veľa. Detail hríbika je /{číslo},
     * čísla sa dajú zapísať len ako /?, /??, … – preto sú pred nimi vylúčené krátke routy webu.
     * Nová routa webu s ≤ 6 znakmi → pridať ju do EXCLUDE (test na to upozorní).
     */
    public const IOS_EXCLUDE = [
        '/api/*', '/admin*', '/_*', '/.well-known/*', '/blog*', '/kraj/*', '/pohorie/*', '/comment/*', '/mushroom/*', '/privacy/*',
        '/hladat*', '/rozcestnik*', '/*/nahlasit', '/about', '/login', '/logout', '/contact', '/feedback',
    ];
    public const IOS_INCLUDE = ['/', '/leaderboard', '/?', '/??', '/???', '/????', '/?????', '/??????'];

    public function __construct(
        /** SHA-256 odtlačky podpisových certifikátov Android appky (Play Console → Integrita aplikácie). */
        #[Autowire('%app_links.android_sha256%')]
        private readonly array $androidSha256,
    ) {
    }

    #[Route('/.well-known/apple-app-site-association', name: 'apple_app_site_association', methods: ['GET'])]
    public function apple(): JsonResponse
    {
        $components = [
            ...array_map(fn (string $p) => ['/' => $p, 'exclude' => true], self::IOS_EXCLUDE),
            ...array_map(fn (string $p) => ['/' => $p], self::IOS_INCLUDE),
        ];

        return $this->cached(new JsonResponse([
            'applinks' => [
                'details' => [[
                    'appIDs' => [self::IOS_TEAM_ID . '.' . self::APP_ID],
                    'components' => $components,
                ]],
            ],
        ]));
    }

    #[Route('/.well-known/assetlinks.json', name: 'android_asset_links', methods: ['GET'])]
    public function android(): JsonResponse
    {
        $statements = $this->androidSha256 === [] ? [] : [[
            'relation' => ['delegate_permission/common.handle_all_urls'],
            'target' => [
                'namespace' => 'android_app',
                'package_name' => self::APP_ID,
                'sha256_cert_fingerprints' => array_values($this->androidSha256),
            ],
        ]];

        return $this->cached(new JsonResponse($statements));
    }

    private function cached(JsonResponse $response): JsonResponse
    {
        $response->setEncodingOptions(JSON_UNESCAPED_SLASHES);
        $response->setPublic();
        $response->setMaxAge(3600);

        return $response;
    }
}
