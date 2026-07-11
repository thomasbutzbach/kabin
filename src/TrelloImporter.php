<?php

declare(strict_types=1);

namespace Kabin;

use Kabin\Http\ApiException;
use Kabin\Repository\OrderedTable;

/**
 * Importiert einen Trello-Board-Export (JSON) als neues kabin-Board.
 *
 * Aus dem Export werden nur die relevanten Teile übernommen:
 *   - board.name           -> Board-Name
 *   - lists (offen)         -> Lanes, sortiert nach Trello-`pos`
 *   - cards (name/desc)     -> Karten (headline/body), Lane über idList
 * Trello-`closed` (archiviert) wird zu kabin-`archived_at`. Alles andere
 * (actions, checklists, members, prefs …) wird ignoriert.
 */
final class TrelloImporter
{
    private Database $db;

    public function __construct(Database $db)
    {
        $this->db = $db;
    }

    /**
     * @param array<string,mixed> $export dekodierter Trello-Export
     * @return array{board_id:int,name:string,lanes:int,active_cards:int,archived_cards:int}
     */
    public function import(array $export): array
    {
        if (!isset($export['lists']) || !\is_array($export['lists'])
            || !isset($export['cards']) || !\is_array($export['cards'])) {
            throw ApiException::badRequest('Kein gültiger Trello-Export: "lists" oder "cards" fehlen.');
        }

        $name = isset($export['name']) && \is_string($export['name']) && \trim($export['name']) !== ''
            ? \trim($export['name'])
            : 'Trello-Import';

        return $this->db->transaction(function (Database $db) use ($name, $export): array {
            $boardId = $this->createBoard($db, $name);
            $laneMap = $this->createLanes($db, $boardId, $export['lists']);
            return ['board_id' => $boardId, 'name' => $name, 'lanes' => \count($laneMap)]
                + $this->createCards($db, $laneMap, $export['cards']);
        });
    }

    private function createBoard(Database $db, string $name): int
    {
        $position = (new OrderedTable($db, 'board'))->appendPosition();
        $db->run(
            'INSERT INTO board (name, position) VALUES (:name, :position)',
            ['name' => $this->clip($name, 255), 'position' => $position]
        );

        return $db->lastInsertId();
    }

    /**
     * Legt offene Listen (sortiert nach pos) als Lanes an.
     *
     * @param array<int,mixed> $lists
     * @return array<string,int> Trello-Listen-ID => Lane-ID
     */
    private function createLanes(Database $db, int $boardId, array $lists): array
    {
        $open = \array_filter($lists, static fn ($l): bool => \is_array($l) && empty($l['closed']));
        \usort($open, static fn ($a, $b): int => ($a['pos'] ?? 0) <=> ($b['pos'] ?? 0));

        $laneMap  = [];
        $position = Positioning::STEP;
        foreach ($open as $list) {
            $id = (string) ($list['id'] ?? '');
            if ($id === '') {
                continue;
            }
            $title = isset($list['name']) && \is_string($list['name']) && \trim($list['name']) !== ''
                ? \trim($list['name']) : '(ohne Titel)';

            $db->run(
                'INSERT INTO lane (board_id, title, position) VALUES (:board_id, :title, :position)',
                ['board_id' => $boardId, 'title' => $this->clip($title, 255), 'position' => $position]
            );
            $laneMap[$id] = $db->lastInsertId();
            $position += Positioning::STEP;
        }

        return $laneMap;
    }

    /**
     * Legt Karten an. Karten ohne importierte Lane werden übersprungen.
     * Trello-closed -> archiviert.
     *
     * @param array<string,int> $laneMap
     * @param array<int,mixed>  $cards
     * @return array{active_cards:int,archived_cards:int}
     */
    private function createCards(Database $db, array $laneMap, array $cards): array
    {
        // Nach Lane gruppieren.
        $byLane = [];
        foreach ($cards as $card) {
            if (!\is_array($card)) {
                continue;
            }
            $listId = (string) ($card['idList'] ?? '');
            if (!isset($laneMap[$listId])) {
                continue; // Liste nicht importiert (geschlossen/Waise)
            }
            $byLane[$listId][] = $card;
        }

        $active = 0;
        $archived = 0;
        foreach ($byLane as $listId => $laneCards) {
            \usort($laneCards, static fn ($a, $b): int => ($a['pos'] ?? 0) <=> ($b['pos'] ?? 0));

            $position = Positioning::STEP;
            foreach ($laneCards as $card) {
                $headline = isset($card['name']) && \is_string($card['name']) && \trim($card['name']) !== ''
                    ? \trim($card['name']) : '(ohne Titel)';
                $body     = isset($card['desc']) && \is_string($card['desc']) ? $card['desc'] : '';
                $isClosed = !empty($card['closed']);

                $db->run(
                    'INSERT INTO card (lane_id, headline, body, position, archived_at)
                          VALUES (:lane_id, :headline, :body, :position, :archived_at)',
                    [
                        'lane_id'     => $laneMap[$listId],
                        'headline'    => $headline,
                        'body'        => $body,
                        'position'    => $position,
                        'archived_at' => $isClosed ? \date('Y-m-d H:i:s') : null,
                    ]
                );
                $position += Positioning::STEP;
                $isClosed ? $archived++ : $active++;
            }
        }

        return ['active_cards' => $active, 'archived_cards' => $archived];
    }

    private function clip(string $value, int $max): string
    {
        return \mb_strlen($value) > $max ? \mb_substr($value, 0, $max) : $value;
    }
}
