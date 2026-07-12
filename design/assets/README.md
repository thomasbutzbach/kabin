# kabin – abgeleitete Marken-Assets

Alle Dateien hier sind aus `../kabin-logo.svg` (der freigestellten, korrigierten
Fassung) abgeleitet. Farbe Tannengrün `#2f6f5c`, Papier `#f2ede3`.

## Vektor-Quellen

| Datei | Inhalt |
|---|---|
| `kabin-logo.svg` | Volles Logo (Signet + Wortmarke), grün, transparent |
| `kabin-logo-mono-ink.svg` | dito einfarbig Tinte `#2c2823` (heller Grund) |
| `kabin-logo-mono-paper.svg` | dito einfarbig Papier `#fffdf9` (dunkler/farbiger Grund) |
| `kabin-signet.svg` | Signet solo (Hütte + Tanne), quadratisch, grün |
| `kabin-signet-ink.svg` / `-paper.svg` | Signet solo in Tinte / Papier |
| `kabin-k.svg` | „k"-Glyphe der Wortmarke, quadratisch – Basis fürs kleine Favicon |
| `favicon.svg` | **„k"**, theme-adaptiv (grün auf hellen, papierfarben auf dunklen Tabs) |

## Raster (abgeleitet)

| Datei | Größe | Verwendung |
|---|---|---|
| `favicon.ico` | 16+32+48 | klassisches Tab-Icon (**„k"-Variante**) |
| `apple-touch-icon.png` | 180×180 | iOS-Homescreen (Papier-Hütte auf grüner Kachel) |
| `icon-192.png` / `icon-512.png` | 192 / 512 | Android / PWA (maskable-tauglich gepolstert) |
| `kabin-logo.png` / `@2x` | 980 / 1960 | Logo-Raster (transparent) |
| `kabin-signet.png` | 256 | Signet-Raster (transparent) |

> Die kleinen Zwischen-PNGs (`favicon-16/32/48.png`, `k-16/32/48.png`) sind bewusst
> nicht abgelegt – sie waren nur Bauschritte fürs `favicon.ico` und lassen sich mit
> `rsvg-convert` aus `kabin-k.svg` bzw. `kabin-signet.svg` jederzeit neu erzeugen.

## Einbindung (für später, in `public/index.php` `<head>`)

```html
<link rel="icon" href="/assets/favicon.ico" sizes="any">
<link rel="icon" type="image/svg+xml" href="/assets/favicon.svg">
<link rel="apple-touch-icon" href="/assets/apple-touch-icon.png">
```

Die PNG-/ICO-Dateien nach `public/assets/` kopieren. Für PWA zusätzlich ein
`manifest.webmanifest` mit `icon-192.png` / `icon-512.png` (purpose `maskable`).

## Marken-Aufteilung Favicon

Entschieden: Das **kleine Tab-Icon nutzt die „k"-Glyphe** (`favicon.svg` + `favicon.ico`),
weil sie bei 16/32 px deutlich lesbarer ist als die Hütte. Das **Hütten-Signet**
erscheint auf den größeren Flächen: `apple-touch-icon.png`, PWA-`icon-192/512.png`
sowie im Logo (Header/Login der App).

## Reproduzierbarkeit

Raster werden mit `rsvg-convert` gerendert (korrekte `<mask>`-Unterstützung).
`magick` **nicht** direkt SVGs mit Masken rastern lassen – es füllt die Fläche
falsch; stattdessen erst mit `rsvg-convert` zu PNG, dann mit `magick` komponieren.
