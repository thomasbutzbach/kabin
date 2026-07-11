<?php

declare(strict_types=1);

namespace Kabin;

/**
 * Formt eine card-DB-Zeile in die API-Darstellung um.
 *
 * Liefert sowohl das rohe Markdown (für das Bearbeiten im Frontend) als
 * auch das serverseitig gerenderte, sanitisierte HTML (für die Anzeige).
 */
final class CardPresenter
{
    private Markdown $markdown;

    public function __construct(Markdown $markdown)
    {
        $this->markdown = $markdown;
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    public function present(array $row): array
    {
        return [
            'id'            => (int) $row['id'],
            'lane_id'       => (int) $row['lane_id'],
            'position'      => (int) $row['position'],
            'headline'      => (string) $row['headline'],
            'body'          => (string) $row['body'],
            'headline_html' => $this->markdown->render((string) $row['headline']),
            'body_html'     => $this->markdown->render((string) $row['body']),
            'archived_at'   => $row['archived_at'] !== null ? (string) $row['archived_at'] : null,
        ];
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     * @return array<int,array<string,mixed>>
     */
    public function presentMany(array $rows): array
    {
        return \array_map([$this, 'present'], $rows);
    }
}
