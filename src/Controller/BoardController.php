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
            'SELECT id, name, position FROM board ORDER BY position ASC, id ASC'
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
                'position' => (int) $board['position'],
                'lanes'    => $laneOut,
            ],
        ]);
    }

    /** POST /boards – Board anlegen (ans Ende). */
    public function create(): void
    {
        $name     = $this->requireString('name', 255);
        $position = (new OrderedTable($this->db, 'board'))->appendPosition();

        $this->db->run(
            'INSERT INTO board (name, position) VALUES (:name, :position)',
            ['name' => $name, 'position' => $position]
        );

        Response::json([
            'board' => [
                'id'       => $this->db->lastInsertId(),
                'name'     => $name,
                'position' => $position,
            ],
        ], 201);
    }

    /** PATCH /boards/{id} – umbenennen. */
    public function update(int $id): void
    {
        $this->findBoard($id);
        $name = $this->requireString('name', 255);

        $this->db->run(
            'UPDATE board SET name = :name WHERE id = :id',
            ['name' => $name, 'id' => $id]
        );

        Response::json(['board' => ['id' => $id, 'name' => $name]]);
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
     * @return array<string,mixed>
     */
    private function findBoard(int $id): array
    {
        $board = $this->db->fetchOne('SELECT id, name, position FROM board WHERE id = :id', ['id' => $id]);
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
            'position' => (int) $b['position'],
        ], $boards);
    }
}
