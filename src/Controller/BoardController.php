<?php

declare(strict_types=1);

namespace Kabin\Controller;

use Kabin\CardPresenter;
use Kabin\Database;
use Kabin\Http\ApiException;
use Kabin\Http\Request;
use Kabin\Http\Response;
use Kabin\Repository\OrderedTable;

/**
 * Boards: Übersicht, Voll-Ansicht (Lanes + aktive Karten), CRUD, Sortierung.
 */
final class BoardController extends Controller
{
    private CardPresenter $cards;

    public function __construct(Database $db, Request $request, CardPresenter $cards)
    {
        parent::__construct($db, $request);
        $this->cards = $cards;
    }

    /** GET /boards – Übersicht aller Boards. */
    public function index(): void
    {
        $boards = $this->db->fetchAll(
            'SELECT id, name, color, position FROM board ORDER BY position ASC, id ASC'
        );
        Response::json(['boards' => $this->castBoards($boards)]);
    }

    /** GET /boards/{id} – Board mit Lanes und aktiven (nicht archivierten) Karten. */
    public function show(int $id): void
    {
        $board = $this->findBoard($id);

        $lanes = $this->db->fetchAll(
            'SELECT id, board_id, title, position FROM lane WHERE board_id = :board_id ORDER BY position ASC, id ASC',
            ['board_id' => $id]
        );

        $cards = $this->db->fetchAll(
            'SELECT c.id, c.lane_id, c.headline, c.body, c.position, c.archived_at
               FROM card c
               JOIN lane l ON l.id = c.lane_id
              WHERE l.board_id = :board_id AND c.archived_at IS NULL
              ORDER BY c.position ASC, c.id ASC',
            ['board_id' => $id]
        );

        // Karten den Lanes zuordnen.
        $cardsByLane = [];
        foreach ($this->cards->presentMany($cards) as $card) {
            $cardsByLane[$card['lane_id']][] = $card;
        }

        $laneOut = [];
        foreach ($lanes as $lane) {
            $laneId    = (int) $lane['id'];
            $laneOut[] = [
                'id'       => $laneId,
                'board_id' => (int) $lane['board_id'],
                'title'    => (string) $lane['title'],
                'position' => (int) $lane['position'],
                'cards'    => $cardsByLane[$laneId] ?? [],
            ];
        }

        Response::json([
            'board' => [
                'id'       => (int) $board['id'],
                'name'     => (string) $board['name'],
                'color'    => $board['color'] !== null ? (string) $board['color'] : null,
                'position' => (int) $board['position'],
                'lanes'    => $laneOut,
            ],
        ]);
    }

    /** POST /boards – Board anlegen (ans Ende). */
    public function create(): void
    {
        $name     = $this->requireString('name', 255);
        $color    = $this->optionalColor('color');
        $position = (new OrderedTable($this->db, 'board'))->appendPosition();

        $this->db->run(
            'INSERT INTO board (name, color, position) VALUES (:name, :color, :position)',
            ['name' => $name, 'color' => $color, 'position' => $position]
        );

        Response::json([
            'board' => [
                'id'       => $this->db->lastInsertId(),
                'name'     => $name,
                'color'    => $color,
                'position' => $position,
            ],
        ], 201);
    }

    /** PATCH /boards/{id} – umbenennen und/oder Hintergrundfarbe setzen. */
    public function update(int $id): void
    {
        $this->findBoard($id);

        $name     = $this->optionalString('name', 255);
        $hasColor = $this->request->has('color');

        if ($name === null && !$hasColor) {
            throw ApiException::badRequest('Nichts zu aktualisieren.');
        }
        if ($name !== null && $name === '') {
            throw ApiException::badRequest("Feld 'name' darf nicht leer sein.");
        }

        $sets   = [];
        $params = ['id' => $id];
        if ($name !== null) {
            $sets[]         = 'name = :name';
            $params['name'] = $name;
        }
        if ($hasColor) {
            $sets[]          = 'color = :color';
            $params['color'] = $this->optionalColor('color');
        }

        $this->db->run('UPDATE board SET ' . \implode(', ', $sets) . ' WHERE id = :id', $params);

        $board = $this->findBoard($id);
        Response::json(['board' => [
            'id'    => (int) $board['id'],
            'name'  => (string) $board['name'],
            'color' => $board['color'] !== null ? (string) $board['color'] : null,
        ]]);
    }

    /** PATCH /boards/{id}/move – an 0-basierte Position verschieben. */
    public function move(int $id): void
    {
        $this->findBoard($id);
        $index    = $this->requireInt('index');
        $position = (new OrderedTable($this->db, 'board'))->reserveSlot($id, $index);

        $this->db->run(
            'UPDATE board SET position = :position WHERE id = :id',
            ['position' => $position, 'id' => $id]
        );

        Response::json(['board' => ['id' => $id, 'position' => $position]]);
    }

    /** DELETE /boards/{id} – Board samt Lanes und Karten (Kaskade). */
    public function delete(int $id): void
    {
        $this->findBoard($id);
        $this->db->run('DELETE FROM board WHERE id = :id', ['id' => $id]);
        Response::noContent();
    }

    /**
     * GET /boards/{id}/export – Board als schlankes JSON.
     *
     * Bewusst im minimalen Trello-kompatiblen Format (name/lists/cards), damit
     * die exportierte Datei über denselben Importer wieder eingelesen werden
     * kann. Enthält alle Lanes und alle Karten (aktiv + archiviert). Archiviert
     * wird als `closed` abgebildet.
     */
    public function export(int $id): void
    {
        $board = $this->findBoard($id);

        $lanes = $this->db->fetchAll(
            'SELECT id, title, position FROM lane WHERE board_id = :board_id ORDER BY position ASC, id ASC',
            ['board_id' => $id]
        );

        $cards = $this->db->fetchAll(
            'SELECT c.id, c.lane_id, c.headline, c.body, c.position, c.archived_at
               FROM card c
               JOIN lane l ON l.id = c.lane_id
              WHERE l.board_id = :board_id
              ORDER BY c.position ASC, c.id ASC',
            ['board_id' => $id]
        );

        $lists = \array_map(static fn (array $l): array => [
            'id'     => (string) $l['id'],
            'name'   => (string) $l['title'],
            'pos'    => (int) $l['position'],
            'closed' => false,
        ], $lanes);

        $cardsOut = \array_map(static fn (array $c): array => [
            'name'   => (string) $c['headline'],
            'desc'   => (string) $c['body'],
            'idList' => (string) $c['lane_id'],
            'pos'    => (int) $c['position'],
            'closed' => $c['archived_at'] !== null,
        ], $cards);

        Response::json(['export' => [
            'name'  => (string) $board['name'],
            'lists' => $lists,
            'cards' => $cardsOut,
        ]]);
    }

    /**
     * @return array<string,mixed>
     */
    private function findBoard(int $id): array
    {
        $board = $this->db->fetchOne('SELECT id, name, color, position FROM board WHERE id = :id', ['id' => $id]);
        if ($board === null) {
            throw ApiException::notFound('Board nicht gefunden.');
        }

        return $board;
    }

    /**
     * @param array<int,array<string,mixed>> $boards
     * @return array<int,array<string,mixed>>
     */
    private function castBoards(array $boards): array
    {
        return \array_map(static fn (array $b): array => [
            'id'       => (int) $b['id'],
            'name'     => (string) $b['name'],
            'color'    => $b['color'] !== null ? (string) $b['color'] : null,
            'position' => (int) $b['position'],
        ], $boards);
    }
}
