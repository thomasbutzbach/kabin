#!/bin/bash

# kabin Build Script für Shared Hosting Deployment
# Erstellt einen dist/-Ordner mit allen notwendigen Dateien für den FTP-Upload.
#
# kabin hat KEINEN Frontend-Build (reines CSS/JS). Der einzige Build-Schritt
# ist "composer install --no-dev" für die Produktions-Abhängigkeiten
# (Parsedown + HTML Purifier).

set -e  # Exit bei Fehlern

echo "🚀 kabin Build Script gestartet..."

# Farben für Output
GREEN='\033[0;32m'
BLUE='\033[0;34m'
RED='\033[0;31m'
YELLOW='\033[0;33m'
NC='\033[0m' # No Color

# Immer aus dem Projekt-Root arbeiten (dort, wo dieses Skript liegt).
cd "$(dirname "$0")"

VERSION="$(cat VERSION 2>/dev/null || echo 'dev')"
echo -e "${BLUE}📌 Version: ${VERSION}${NC}"

# 1. Alten dist-Ordner entfernen und Struktur neu anlegen
#    Layout spiegelt die App-Root wider:  dist/public ist der DocumentRoot,
#    alles daneben (src, vendor, sql, ...) liegt bewusst AUSSERHALB davon.
echo -e "${BLUE}📁 Bereite dist-Ordner vor...${NC}"
rm -rf dist
mkdir -p dist

# 2. Composer-Metadaten UND Anwendungscode kopieren – BEIDES muss vor dem
#    composer install vorhanden sein: --optimize-autoloader/--classmap-
#    authoritative scannt die PSR-4-Pfade (src/) und baut daraus den Classmap.
#    Fehlt src/ zu diesem Zeitpunkt, fehlen alle Kabin\-Klassen im Classmap
#    und der authoritative Autoloader findet sie zur Laufzeit NICHT (→ 500).
echo -e "${BLUE}📦 Kopiere composer.json / composer.lock...${NC}"
cp composer.json composer.lock dist/

echo -e "${BLUE}📋 Kopiere Anwendungscode (src, sql)...${NC}"
cp -r src dist/src
cp -r sql dist/sql

# 3. Produktions-Abhängigkeiten bauen.
#    --working-dir=dist installiert vendor/ direkt nach dist/, ohne das
#    lokale Entwicklungs-vendor/ anzufassen. Der Classmap enthält jetzt auch
#    die Kabin\-Klassen, weil dist/src/ oben bereits kopiert wurde.
if ! command -v composer >/dev/null 2>&1; then
    echo -e "${RED}✗ Composer nicht gefunden. Bitte Composer installieren (https://getcomposer.org).${NC}"
    exit 1
fi

echo -e "${BLUE}🎼 Installiere Produktions-Abhängigkeiten (composer --no-dev)...${NC}"
composer install \
    --no-dev \
    --optimize-autoloader \
    --classmap-authoritative \
    --no-interaction \
    --no-progress \
    --working-dir=dist

# 4. Öffentlichen Ordner (DocumentRoot) kopieren – inkl. .htaccess
echo -e "${BLUE}🌐 Kopiere öffentlichen Ordner (public → DocumentRoot)...${NC}"
cp -r public dist/public

# 5. Metadateien
echo -e "${BLUE}🗂️  Kopiere Metadateien (VERSION, config.example.php)...${NC}"
cp VERSION dist/VERSION
cp config.example.php dist/config.example.php

# 6. Sicherheits-Checks: Secrets dürfen NIE ins dist gelangen.
echo -e "${BLUE}🔒 Prüfe, dass keine Secrets ausgeliefert werden...${NC}"
if [ -f "dist/config.local.php" ]; then
    echo -e "${RED}✗ FEHLER: dist/config.local.php gefunden – wird entfernt!${NC}"
    rm -f dist/config.local.php
fi
# Aufräumen, falls von einem früheren cp doch Runtime-/Secret-Dateien
# in public/ gelandet sein sollten.
rm -f dist/public/config.local.php dist/login_throttle.json dist/public/login_throttle.json 2>/dev/null || true

# 7. .htaccess prüfen (FTP-Clients blenden Dotfiles gern aus!)
echo -e "${BLUE}🔍 Prüfe .htaccess im DocumentRoot...${NC}"
if [ -f "dist/public/.htaccess" ]; then
    echo -e "${GREEN}✓ public/.htaccess vorhanden${NC}"
else
    echo -e "${RED}✗ WARNUNG: public/.htaccess fehlt! Rewrites funktionieren dann nicht.${NC}"
fi

# 8. Deployment-Anleitung erstellen
echo -e "${BLUE}📝 Erstelle Deployment-Anleitung...${NC}"
cat > dist/DEPLOYMENT.txt <<EOF
kabin – Deployment-Anleitung
============================

Build-Datum:    $(date '+%Y-%m-%d %H:%M:%S')
Build-Version:  ${VERSION}

ZIEL-STRUKTUR AUF DEM SERVER
============================

kabin trennt strikt zwischen öffentlichem DocumentRoot (public/) und
privatem Anwendungscode (src/, vendor/, sql/, Konfiguration). Der private
Teil MUSS eine Ebene ÜBER dem DocumentRoot liegen und darf niemals direkt
über den Browser erreichbar sein.

/kabin/                         ← App-Root (PRIVAT, nicht öffentlich!)
├── config.local.php            ← wird vom Installer erzeugt (Secrets!)
├── config.example.php          ← Referenz-Vorlage
├── VERSION
├── login_throttle.json         ← wird zur Laufzeit erzeugt (nicht hochladen)
├── src/                        ← PHP-Anwendungscode
├── sql/                        ← Schema (vom Installer benötigt)
├── vendor/                     ← Composer-Abhängigkeiten (--no-dev)
└── public/                     ← DocumentRoot (ÖFFENTLICH)
    ├── index.php               ← App-Shell
    ├── install.php             ← Installer (deaktiviert sich nach Setup)
    ├── .htaccess               ← Apache-Rewrites + Security-Header
    ├── api/index.php           ← JSON-API Front-Controller
    └── assets/                 ← CSS / JS / SortableJS

WICHTIG: Die Pfadauflösung ist relativ. Es zählt NICHT, wie der DocumentRoot-
Ordner heißt (public, httpdocs, public_html …), sondern nur, dass der
private App-Root der ELTERNORDNER des DocumentRoots ist.

DEPLOYMENT-SCHRITTE
===================

Variante A – Hoster erlaubt eigenen DocumentRoot (empfohlen)
------------------------------------------------------------
1. Lade den GESAMTEN Inhalt von dist/* nach /kabin/ auf den Server hoch
   (z. B. per FTP). Ergebnis: /kabin/public, /kabin/src, /kabin/vendor …
2. Setze den DocumentRoot der Domain/Subdomain auf /kabin/public.
3. Stelle sicher, dass der App-Root /kabin/ vom PHP-Prozess BESCHREIBBAR ist
   (der Installer legt dort config.local.php an, die Login-Bremse
   login_throttle.json). chmod 755 reicht meist; im Zweifel Support fragen.

Variante B – Fester DocumentRoot (z. B. public_html, nicht verschiebbar)
------------------------------------------------------------------------
Lege die privaten Ordner eine Ebene ÜBER den festen DocumentRoot und den
INHALT von public/ in den DocumentRoot:

  ~/                          ← Home / App-Root (privat)
  ├── config.example.php
  ├── VERSION
  ├── src/
  ├── sql/
  ├── vendor/
  └── public_html/            ← fester DocumentRoot = Inhalt von dist/public/*
      ├── index.php
      ├── install.php
      ├── .htaccess
      ├── api/
      └── assets/

  Also: dist/public/*   → ~/public_html/
        dist/src        → ~/src
        dist/sql        → ~/sql
        dist/vendor     → ~/vendor
        dist/VERSION    → ~/VERSION
        dist/config.example.php → ~/config.example.php

ERSTEINRICHTUNG (INSTALLER)
===========================
1. Öffne https://deine-domain.de/install.php im Browser.
2. Trage DB-Zugangsdaten + gewünschtes Account-Passwort (min. 8 Zeichen) ein.
   Der Installer testet die Verbindung, legt das Schema an (sql/schema.sql),
   hasht das Passwort und schreibt config.local.php in den App-Root.
3. Nach erfolgreichem Setup deaktiviert sich der Installer selbst
   (config.local.php ist vorhanden).

   Alternativ (falls der App-Root nicht schreibbar ist): config.example.php
   zu config.local.php kopieren, DB-Daten von Hand eintragen und das
   Passwort-Hash mit password_hash('...', PASSWORD_DEFAULT) erzeugen.

SICHERHEITSCHECK
================
✓ https://deine-domain.de/../config.local.php ist NICHT erreichbar (liegt außerhalb).
✓ Direktaufruf von /install.php nach dem Setup zeigt "bereits installiert".
✓ .htaccess wurde mit hochgeladen (im FTP-Client versteckte Dateien anzeigen!).
✓ Session-Cookie: bei reinem HTTPS-Betrieb im Installer "HTTPS" ankreuzen
  (setzt das Secure-Flag).

TECHNISCHE ANFORDERUNGEN
========================
- PHP 8.1+ mit PDO (MySQL/MariaDB) und mbstring
- Apache mit mod_rewrite (für die .htaccess-Rewrites)
- MariaDB/MySQL-Datenbank
- HTTPS empfohlen

HINWEISE
========
- vendor/ ist bereits mit --no-dev gebaut; auf dem Server kein Composer nötig.
- login_throttle.json NICHT hochladen – wird zur Laufzeit erzeugt.
- Bei Updates: config.local.php auf dem Server NICHT überschreiben
  (ist ohnehin nicht im dist/ enthalten).

Bei Problemen: PHP-Error-Logs des Hosters prüfen.
EOF

# 9. Zusammenfassung
echo ""
echo -e "${GREEN}✅ Build erfolgreich abgeschlossen!${NC}"
echo ""
echo "📦 Deployment-Struktur (dist/ → /kabin/ auf dem Server):"
echo ""
echo "   dist/                        →  /kabin/ (App-Root, PRIVAT)"
echo "   ├── public/  (ÖFFENTLICH)    →  ├── public/   ← DocumentRoot"
echo "   ├── src/                     →  ├── src/"
echo "   ├── sql/                     →  ├── sql/"
echo "   ├── vendor/                  →  ├── vendor/"
echo "   ├── VERSION                  →  ├── VERSION"
echo "   └── config.example.php       →  └── config.example.php"
echo ""
echo -e "${YELLOW}⚠  config.local.php wird NICHT ausgeliefert – der Installer erzeugt sie.${NC}"
echo ""
echo "🚀 Nächste Schritte:"
echo "   1. Inhalt von dist/* nach /kabin/ hochladen (DocumentRoot → public/)"
echo "   2. https://deine-domain.de/install.php aufrufen und einrichten"
echo "   3. Siehe dist/DEPLOYMENT.txt für Details (auch für festen DocumentRoot)"
echo ""
echo -e "${BLUE}📁 Dateien bereit in: $(pwd)/dist/${NC}"
echo -e "${BLUE}📖 Deployment-Anleitung: $(pwd)/dist/DEPLOYMENT.txt${NC}"

# 10. Größenanalyse
DIST_SIZE=$(du -sh dist | cut -f1)
echo ""
echo -e "${BLUE}💾 Gesamtgröße: ${DIST_SIZE}${NC}"
echo ""
