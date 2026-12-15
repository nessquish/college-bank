<?php
declare(strict_types=1);

final class OfferController
{
    public function __construct(private OfferModel $offers)
    {
    }

    public function index(): void
    {
        $types = ['help' => 'Помощь', 'skill' => 'Обмен навыками', 'request' => 'Запрос'];
        $statuses = ['active' => 'Активно', 'closed' => 'Закрыто'];
        $action = $_GET['action'] ?? (isset($_GET['id']) ? 'view' : 'catalog');
        $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
        $user = current_user();
        $userId = (int) ($user['id'] ?? 0);
        $offer = null;
        $alreadyRequested = false;
        $entries = [];
        $categories = [];
        $errors = [];
        $error = null;

        if (!in_array($action, ['catalog', 'mine', 'view', 'create', 'edit', 'delete'], true)) {
            http_response_code(404);
            $error = 'Страница не найдена.';
        } elseif ($isPost && !in_array($action, ['create', 'edit', 'delete'], true)) {
            http_response_code(405);
            header('Allow: GET, HEAD');
            $error = 'Это действие недоступно.';
        }

        if ($error === null && in_array($action, ['mine', 'create', 'edit', 'delete'], true)) {
            require_login();
        }

        if ($error === null && in_array($action, ['view', 'edit', 'delete'], true)) {
            if ($id !== false) {
                $offer = $this->offers->find($id);
            }

            if ($offer === null || ($action === 'view' && $offer['status'] !== 'active' && (int) $offer['user_id'] !== $userId)) {
                http_response_code(404);
                $error = 'Предложение не найдено.';
            } elseif ($action !== 'view' && (int) $offer['user_id'] !== $userId) {
                http_response_code(403);
                $error = 'Управлять предложением может только его автор.';
            } elseif ($action === 'view' && $user && (int) $offer['user_id'] !== $userId) {
                $alreadyRequested = $this->offers->hasRequest($id, $userId);
            }
        }

        $catalogFilters = ['q' => '', 'type' => '', 'category' => '', 'sort' => 'created_at', 'dir' => 'desc'];
        $catalogPage = 1;
        $lastPage = 1;
        if ($error === null && in_array($action, ['catalog', 'create', 'edit'], true)) {
            $categories = $this->offers->categories();
        }

        if ($error === null && $action === 'catalog') {
            $allowed = ['type' => $types, 'category' => $categories,
                'sort' => ['created_at' => true, 'title' => true], 'dir' => ['asc' => true, 'desc' => true]];
            foreach ($allowed as $name => $options) {
                $input = $_GET[$name] ?? '';
                if (is_string($input) && isset($options[$input])) {
                    $catalogFilters[$name] = $input;
                }
            }

            $search = $_GET['q'] ?? '';
            if (is_string($search) && preg_match('/\A[^\x00]{0,100}\z/u', trim($search))) {
                $catalogFilters['q'] = trim($search);
            }

            $requestedPage = filter_var($_GET['page'] ?? '1', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            [$entries, $catalogPage, $lastPage] = $this->offers->getActive($catalogFilters, $requestedPage ?: 1);
        } elseif ($error === null && $action === 'mine') {
            $entries = $this->offers->getByOwner($userId);
        }

        $values = $offer ?? ['title' => '', 'description' => '', 'type' => 'help', 'category_id' => '', 'status' => 'active'];
        $hasFilters = $catalogFilters['q'] !== '' || $catalogFilters['type'] !== '' || $catalogFilters['category'] !== '';

        if ($error === null && $isPost) {
            if (!verify_csrf($_POST['csrf'] ?? null)) {
                http_response_code(403);
                $error = 'Форма устарела. Открой её заново и повтори действие.';
            } elseif ($action === 'delete') {
                $this->offers->delete($id, $userId);
                flash_set('Предложение удалено.');
                header('Location: offers.php?action=mine', true, 303);
                exit;
            } else {
                foreach (['title', 'description', 'type', 'category_id', 'status'] as $name) {
                    $input = $_POST[$name] ?? '';
                    $values[$name] = is_string($input) && preg_match('//u', $input) ? trim($input) : '';
                }
                foreach (['title' => 100, 'description' => 3000] as $name => $limit) {
                    if ($values[$name] === '') {
                        $errors[$name] = $name === 'title' ? 'Введи название.' : 'Добавь описание.';
                    } elseif (str_len($values[$name]) > $limit) {
                        $errors[$name] = "Максимум $limit символов.";
                    }
                }
                if (!isset($types[$values['type']])) {
                    $errors['type'] = 'Выбери тип предложения.';
                }
                if (!isset($categories[$values['category_id']])) {
                    $errors['category_id'] = 'Выбери категорию.';
                }
                if ($action === 'edit' && !isset($statuses[$values['status']])) {
                    $errors['status'] = 'Выбери статус.';
                }

                if (!$errors) {
                    $fields = [$values['title'], $values['description'], $values['type'], $values['category_id']];
                    if ($action === 'create') {
                        $id = $this->offers->create($fields, $userId);
                        $saved = true;
                    } else {
                        $saved = $this->offers->update($id, $userId, $fields, $values['status']);
                    }

                    if ($saved) {
                        flash_set($action === 'create' ? 'Предложение опубликовано.' : 'Изменения сохранены.');
                        header('Location: offers.php?id=' . $id, true, 303);
                        exit;
                    }
                    http_response_code(404);
                    $error = 'Предложение больше недоступно.';
                }
            }
        }

        $titles = [
            'catalog' => 'Предложения', 'mine' => 'Мои предложения', 'view' => $offer['title'] ?? '',
            'create' => 'Новое предложение', 'edit' => 'Редактирование предложения', 'delete' => 'Удалить предложение?',
        ];
        $title = $error ?? $titles[$action];
        $notice = $error === null && in_array($action, ['view', 'mine'], true) ? flash_get() : null;
        require __DIR__ . '/../Views/offers/index.php';
    }
}
