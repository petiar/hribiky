# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this project is

**Hríbiky.sk** — platforma na mapovanie turistických rozcestníkov (tzv. "hríbikov"). Nie je to o hubárstve — "hríbik" je slangový výraz pre turistický rozcestník. Stránka slúži na zdieľanie zaujímavých miest, turistiku a cykloturistiku. Obsahuje AI-generovaný blog o lokalitách.

## Commands

```bash
# Závislostiach
composer install

# Cache
php bin/console cache:clear

# Databáza
php bin/console doctrine:migrations:migrate

# Assets
php bin/console importmap:install
php bin/console assets:install public

# Testy
php bin/phpunit
php bin/phpunit --filter=TestClassName

# Custom príkazy
php bin/console app:generate-blog-posts   # Generuje AI blogposty z hríbikov + publikuje naplánované
php bin/console app:count-mushrooms       # Štatistiky
php bin/console app:resolve-locations     # Obec/okres/kraj/pohorie pre hríbiky bez polohy (--all = všetky)
```

## Architecture

### Entities
- **Mushroom** — hlavná entita, turistický rozcestník s GPS súradnicami, fotkami, popisom. Pole `blogPostGenerated` sleduje či už má vygenerovaný blog.
- **BlogPost** — AI-generovaný článok z hríbika. Slug je unikátny, `published=false` kým nie je naplánovaný čas.
- **Photo** — fotka priradená k Mushroom, MushroomComment alebo BlogPost (nullable FK na každý).
- **MushroomComment** — update/komentár k hríbiku od používateľa.
- **MushroomEditLink** — jednorazový odkaz na editáciu popisu hríbika (OneToOne na Mushroom).
- **User** — admin účet, `ROLE_RELIABLE_THRESHOLD = 20`.
- **MushroomReport** — hlásenie problému s hríbikom („Nahlásiť problém“ na detaile, `POST /{id}/nahlasit`, API `POST /api/mushrooms/{id}/reports`). Typy v enume `ReportType` — **nový typ = nový `case` + preklady `report.type.*` a `report.type_help.*` (sk, cs)**, formulár, admin aj `GET /api/report-types` sa prispôsobia; `ReportTypeTest` stráži preklady. Validácia a dedup (hríbik + typ + IP za 24 h) v `MushroomReportService`, ochrana webu `SpamGuard` + rate limiter `mushroom_report`. Admin: EasyAdmin → Hlásenia (počet nových v menu).

### Blog generovanie (kľúčový flow)
1. `GenerateBlogPostsCommand` — spúšťa sa crono jobom:
   - Najprv publikuje naplánované posty (`publishedAt <= now`)
   - Potom vygeneruje 1 nový post pre hríbik kde `blogPostGenerated = false`
2. `BlogPostGeneratorService` — volá Anthropic API (claude-sonnet-4-6, max 8192 tokenov)
   - Odpoveď NIE JE JSON — používa oddeľovače `===TITLE===`, `===DESCRIPTION===`, `===TAGS===`, `===TEXT===`
   - `parseResponse()` extrahuje sekcie cez regex
   - `fixHtml()` opraví div-y na p/h2 tagy
3. Command tiež skopíruje náhodnú fotku z hríbika do BlogPostu

### Fotky
- Ukladajú sa do `public/uploads/photos/` (gitignorované, len na produkcii)
- `photo.path` = len názov súboru (napr. `abc123.jpg`)
- V šablónach: `asset('uploads/photos/' ~ photo.path)`

### Admin
- EasyAdmin 4 na `/admin`, vyžaduje `ROLE_ADMIN`
- `BlogPostCrudController` má akciu "Zobraziť na webe" → `/blog/{slug}`

### SEO
- Sitemap na `/sitemap.xml` (mushroom detail + blog posty + blog index)
- Blog show šablóna má JSON-LD `BlogPosting` + `BreadcrumbList`
- OG tagy na všetkých verejných stránkach
- Titulky a meta popisy: preklady `seo.*` (sk/cs); filter `meta_text` (`src/Twig/SeoExtension.php`) čistí a oreže text na 155 znakov
- Detail hríbika: `<h1>`, popis od autora (≥ 70 znakov) alebo poskladaný z údajov; hlavná stránka: skrytý `<h1>`, JSON-LD `WebSite` + `SearchAction` + `Organization`
- JSON-LD cez `json_encode` s `JSON_UNESCAPED_SLASHES` musí mať aj `JSON_HEX_TAG` (inak `</script>` v texte od používateľa ukončí skript)
- Related posts podľa tagov na konci článku
- Článok o hríbiku (cez `MushroomArticleLink`) má riadok pod nadpisom a rámik s odkazmi na detail, pohorie, kraj + hríbiky v okolí; JSON-LD `about`
- `BlogPost::setText()` čistí HTML (`App\Util\BlogHtml`: &nbsp;, prázdne odrážky); existujúce články `app:clean-blog-html` (deploy)
- Poloha slovami na detaile: obec, okres, kraj (Nominatim, `ReverseGeocoder`) + pohorie z lokálnych OSM dát (`MountainRangeLocator`, `data/geomorfologia/`). Ukladá `app:resolve-locations` (deploy + cron), presun hríbika vynuluje `locationResolvedAt`
- Stránky pohorí a krajov: `/pohoria-a-kraje`, `/pohorie/{slug}`, `/kraj/{slug}` (`AreaController`, `AreaCatalog` — bez tabuľky, z polí hríbikov; slug zo slovenského názvu, Twig filter `area_slug`). Oblasti s < 2 hríbikmi majú noindex a nie sú v sitemap
- „Hríbiky v okolí“ na detaile: `MushroomRepository::findNeighbours()` (obdĺžnik v DQL + haversine v PHP — testy bežia na SQLite, nepoužívaj MySQL-only funkcie)

### API
- `ApiKeyListener` validuje `IOS_API_KEY` pre mobilné endpointy
- Universal Links / App Links (`AppLinksController`): `/.well-known/apple-app-site-association` a `/.well-known/assetlinks.json` — appka otvára len úvod, detail `/{id}` a `/leaderboard`. **Nová routa webu s ≤ 6 znakmi → pridať do `IOS_EXCLUDE`** (`AppLinksControllerTest` na to upozorní). Android odtlačky: parameter `app_links.android_sha256` v `services.yaml`. Preklad ciest v appke: `hribiky_react/app/+native-intent.tsx`
- `BlacklistRequestListener` (priority 255) blokuje IP adresy

## Key config

```yaml
# config/services.yaml
photos_directory: '%kernel.project_dir%/public/uploads/photos'
```

```
# .env (required)
DATABASE_URL=mysql://...
ANTHROPIC_API_KEY=...
IOS_API_KEY=...
```

## Jazykové konvencie
- Komentáre a strings v slovenčine
- Entita "Mushroom" = turistický rozcestník (nie huba)
- "hríbik" = slang pre rozcestník