# Hlásenia problémov s hríbikom

Používateľ môže nahlásiť, že hríbik je zničený, poškodený, je duplicitou iného, má zlú polohu a podobne. Hlásenia spracúva administrátor, verejne sa nezobrazujú.

## `GET /api/report-types`

Zoznam typov hlásení s preloženými názvami. **API kľúč netreba.** Appka z neho postaví formulár, takže typ, ktorý pribudne na serveri, sa v nej zobrazí bez novej verzie.

| Parameter | Hodnoty | Predvolené |
|---|---|---|
| `lang` (query) | `sk`, `cs`, `en` | `sk` (aj pre neznámu hodnotu). Pre `en` zatiaľ prídu slovenské texty. |

Odpoveď `200`, pole v poradí, v akom sa majú zobraziť:

```json
[
  {
    "type": "destroyed",
    "label": "Zničený alebo už tam nie je",
    "help": "Hríbik je zlomený, vyvrátený alebo z miesta úplne zmizol.",
    "requires_text": false,
    "needs_duplicate_target": false
  },
  {
    "type": "duplicate",
    "label": "Duplicita (je na mape dvakrát)",
    "help": "Ten istý hríbik je v databáze pridaný ešte raz.",
    "requires_text": false,
    "needs_duplicate_target": true
  }
]
```

| Pole | Význam |
|---|---|
| `type` | Hodnota, ktorá sa posiela v `POST`. Stabilná, existujúce hodnoty sa nemenia. |
| `label`, `help` | Názov typu a krátke vysvetlenie pod ním. |
| `requires_text` | `true` = pole `text` je povinné. |
| `needs_duplicate_target` | `true` = formulár má ponúknuť výber pôvodného hríbika (`duplicate_of`), napr. z [`/api/mushrooms/nearby`](mushrooms.md#get-apimushroomsnearby). Ak ho používateľ nevyberie, je povinný `text`. |

Typy v súčasnosti: `destroyed`, `damaged`, `duplicate`, `wrong_location`, `wrong_info`, `inappropriate`, `other`. Môžu pribudnúť ďalšie (viď [spätná kompatibilita](README.md#spätná-kompatibilita)).

## `POST /api/mushrooms/{id}/reports`

Nahlásenie problému so **schváleným** hríbikom. Vyžaduje `Api-Key`. Telo `multipart/form-data` (alebo `application/x-www-form-urlencoded`).

| Pole | Povinné | Popis |
|---|---|---|
| `type` | áno | Jedna z hodnôt `type` z `GET /api/report-types`. |
| `text` | podľa typu | Poznámka, najviac 2000 znakov. Povinná, ak má typ `requires_text`, a pri duplicite bez `duplicate_of`. |
| `duplicate_of` | nie | ID pôvodného hríbika, len pri type s `needs_duplicate_target`. Pri iných typoch sa ignoruje. |
| `email` | nie | Kontakt na doplňujúce otázky. Nezverejňuje sa. |

### Odpovede

| Situácia | Status | Telo |
|---|---|---|
| Hlásenie uložené | `201` | `{"status": "ok", "id": 15}` |
| To isté hlásenie (hríbik + typ) z rovnakej IP za posledných 24 h | `200` | `{"status": "ok", "id": null}`. Pre používateľa je nahlásené, server ho len neuložil druhýkrát. |
| Neznámy alebo chýbajúci `type` | `422` | `{"status": "error", "code": "invalid_report_type", "field": "type", "message": "…", "id": null}` |
| Chýba povinný text | `422` | `code: "text_required"`, `field: "text"` |
| Text je dlhší ako 2000 znakov | `422` | `code: "text_too_long"`, `field: "text"` |
| Neplatný e-mail | `422` | `code: "invalid_email"`, `field: "email"` |
| Duplicita bez `duplicate_of` aj bez textu | `422` | `code: "duplicate_target_required"`, `field: "duplicate_of"` |
| `duplicate_of` nie je iný schválený hríbik | `422` | `code: "invalid_duplicate_target"`, `field: "duplicate_of"` |
| Hríbik neexistuje alebo nie je schválený | `404` | `{"status": "error", "code": "mushroom_not_found", "message": "…", "id": null}` |
| Viac ako 10 hlásení za hodinu z jednej IP | `429` | `{"status": "error", "code": "too_many_requests", "message": "…", "id": null}` |
| Chýba alebo neplatný `Api-Key` | `401` / `403` | viď [README](README.md#chybové-odpovede) |

Všetky chyby okrem `429` a sieťových sú trvalé, opakovanie rovnakého requestu nepomôže.
