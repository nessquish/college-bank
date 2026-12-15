<?php
declare(strict_types=1);

final class OfferModel
{
    private const SELECT_OFFER = 'SELECT o.id, o.user_id, o.category_id, o.type, o.title, o.description,
                                        o.status, o.created_at, u.name AS author, c.name AS category
                                 FROM offers o JOIN users u ON u.id = o.user_id
                                 LEFT JOIN categories c ON c.id = o.category_id';

    public function __construct(private PDO $pdo)
    {
    }

    public function categories(): array
    {
        return $this->pdo->query('SELECT id, name FROM categories ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare(self::SELECT_OFFER . " WHERE o.id = ? AND o.status <> 'deleted'");
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    public function hasRequest(int $offerId, int $senderId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM requests WHERE offer_id = ? AND sender_id = ?');
        $stmt->execute([$offerId, $senderId]);
        return (bool) $stmt->fetchColumn();
    }

    public function getByOwner(int $userId): array
    {
        $stmt = $this->pdo->prepare(self::SELECT_OFFER . "
            WHERE o.user_id = ? AND o.status <> 'deleted' ORDER BY o.created_at DESC, o.id DESC");
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    /** @return array{0: array, 1: int, 2: int} Публикации, текущая страница и число страниц. */
    public function getActive(array $catalogFilters, int $requestedPage): array
    {
        // Встроенный LOWER в SQLite обрабатывает только ASCII.
        $upper = preg_split('//u', 'АБВГДЕЁЖЗИЙКЛМНОПРСТУФХЦЧШЩЪЫЬЭЮЯ', -1, PREG_SPLIT_NO_EMPTY);
        $lower = preg_split('//u', 'абвгдеёжзийклмнопрстуфхцчшщъыьэюя', -1, PREG_SPLIT_NO_EMPTY);
        $cyrillic = array_combine($upper, $lower);
        $fold = static fn (string $value): string => strtr(strtolower($value), $cyrillic);
        if ($this->pdo instanceof \Pdo\Sqlite) {
            $this->pdo->createFunction('catalog_lower', $fold, 1);
        } else {
            $this->pdo->sqliteCreateFunction('catalog_lower', $fold, 1);
        }

        $where = ["o.status = 'active'"];
        $params = [];
        if ($catalogFilters['q'] !== '') {
            $where[] = "(catalog_lower(o.title) LIKE catalog_lower(?) ESCAPE '!' OR catalog_lower(o.description) LIKE catalog_lower(?) ESCAPE '!')";
            $pattern = '%' . strtr($catalogFilters['q'], ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $params = [$pattern, $pattern];
        }
        if ($catalogFilters['type'] !== '') {
            $where[] = 'o.type = ?';
            $params[] = $catalogFilters['type'];
        }
        if ($catalogFilters['category'] !== '') {
            $where[] = 'o.category_id = ?';
            $params[] = (int) $catalogFilters['category'];
        }
        $sortColumns = ['created_at' => 'o.created_at', 'title' => 'catalog_lower(o.title)'];
        $directions = ['asc' => 'ASC', 'desc' => 'DESC'];
        $order = ($sortColumns[$catalogFilters['sort']] ?? $sortColumns['created_at'])
            . ' ' . ($directions[$catalogFilters['dir']] ?? $directions['desc']);
        $conditions = implode(' AND ', $where);
        $count = $this->pdo->prepare("SELECT COUNT(*) FROM offers o WHERE $conditions");
        $count->execute($params);
        $pageSize = 10;
        $total = (int) $count->fetchColumn();
        $lastPage = max(1, intdiv($total + $pageSize - 1, $pageSize));
        $catalogPage = min($requestedPage, $lastPage);
        $stmt = $this->pdo->prepare(self::SELECT_OFFER . " WHERE $conditions ORDER BY $order, o.id DESC LIMIT ? OFFSET ?");
        foreach ($params as $index => $value) {
            $stmt->bindValue($index + 1, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(count($params) + 1, $pageSize, PDO::PARAM_INT);
        $stmt->bindValue(count($params) + 2, ($catalogPage - 1) * $pageSize, PDO::PARAM_INT);
        $stmt->execute();
        return [$stmt->fetchAll(), $catalogPage, $lastPage];
    }

    public function create(array $fields, int $userId): int
    {
        $stmt = $this->pdo->prepare('INSERT INTO offers
            (title, description, type, category_id, user_id, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)');
        $stmt->execute([...$fields, $userId]);
        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, int $userId, array $fields, string $status): bool
    {
        $stmt = $this->pdo->prepare("UPDATE offers SET title = ?, description = ?, type = ?, category_id = ?,
            status = ?, updated_at = CURRENT_TIMESTAMP
            WHERE id = ? AND user_id = ? AND status <> 'deleted'");
        $stmt->execute([...$fields, $status, $id, $userId]);
        return $stmt->rowCount() > 0;
    }

    public function delete(int $id, int $userId): void
    {
        $stmt = $this->pdo->prepare("UPDATE offers SET status = 'deleted', updated_at = CURRENT_TIMESTAMP
            WHERE id = ? AND user_id = ? AND status <> 'deleted'");
        $stmt->execute([$id, $userId]);
    }
}
