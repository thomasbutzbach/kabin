<?php

declare(strict_types=1);

namespace Kabin;

use HTMLPurifier;
use HTMLPurifier_Config;
use Parsedown;

/**
 * Zentrale Stelle für Markdown -> sicheres HTML.
 *
 * Pipeline: Parsedown (Safe Mode, HTML im Markdown escaped) rendert,
 * anschließend säubert HTML Purifier das Ergebnis (Defense-in-Depth).
 * Nur hier entsteht auszulieferndes HTML aus Nutzereingaben.
 */
final class Markdown
{
    private Parsedown $parsedown;
    private HTMLPurifier $purifier;

    public function __construct()
    {
        $this->parsedown = new Parsedown();
        $this->parsedown->setSafeMode(true);      // rohes HTML im Markdown wird escaped
        $this->parsedown->setMarkupEscaped(true);
        $this->parsedown->setBreaksEnabled(true);

        $config = HTMLPurifier_Config::createDefault();
        $config->set('Cache.DefinitionImpl', null); // kein Cache-Verzeichnis nötig
        $config->set('HTML.Allowed', \implode(',', [
            'p', 'br', 'hr',
            'strong', 'em', 'del', 'code', 'pre', 'blockquote',
            'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
            'ul', 'ol', 'li',
            'a[href|title]', 'img[src|alt|title]',
            'table', 'thead', 'tbody', 'tr', 'th', 'td',
        ]));
        $config->set('HTML.TargetBlank', true);
        $config->set('AutoFormat.RemoveEmpty', true);

        $this->purifier = new HTMLPurifier($config);
    }

    public function render(string $markdown): string
    {
        if (\trim($markdown) === '') {
            return '';
        }

        $html = $this->parsedown->text($markdown);

        return $this->purifier->purify($html);
    }
}
