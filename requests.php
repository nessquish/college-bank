<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$offerId = requested_offer_id();
$user = current_user();
if ($user === null) {
    redirect($offerId === null ? 'login.php' : 'login.php?offer=' . $offerId);
}
$userId = (int) $user['id'];
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$offer = null;
$error = null;
$message = '';

if (array_key_exists('offer', $_GET)) {
    $stmt = $pdo->prepare("SELECT id, title, user_id FROM offers WHERE id = ? AND status = 'active'");
    $stmt->execute([$offerId ?: 0]);
    $offer = $stmt->fetch() ?: null;
    if (!$offer) {
        http_response_code(404);
        $error = 'Предложение недоступно.';
    } elseif ((int) $offer['user_id'] === $userId) {
        http_response_code(403);
        $error = 'На своё предложение откликнуться нельзя.';
    }
}

$transitions = [
    'accepted' => ['receiver_id', 'Принять'],
    'rejected' => ['receiver_id', 'Отклонить'],
    'cancelled' => ['sender_id', 'Отменить заявку'],
];
$labels = ['pending' => 'Ожидает решения', 'accepted' => 'Принята', 'rejected' => 'Отклонена', 'cancelled' => 'Отменена'];

if ($isPost && $error === null) {
    if (!verify_csrf($_POST['csrf'] ?? null)) {
        http_response_code(403);
        $error = 'Форма устарела. Обнови страницу и попробуй снова.';
    } elseif ($offer) {
        $input = $_POST['message'] ?? '';
        $message = is_string($input) && preg_match('/\A[^\x00]*\z/u', $input) ? trim($input) : '';
        if ($message === '' || str_len($message) > 1000) {
            http_response_code(422);
            $error = 'Введи сообщение длиной от 1 до 1000 символов.';
        } else {
            $stmt = $pdo->prepare("INSERT INTO requests (offer_id, sender_id, receiver_id, message, status, updated_at)
                                   SELECT id, ?, user_id, ?, 'pending', CURRENT_TIMESTAMP FROM offers
                                   WHERE id = ? AND status = 'active' AND user_id <> ?
                                   ON CONFLICT(offer_id, sender_id) DO NOTHING");
            $stmt->execute([$userId, $message, $offerId, $userId]);
            if ($stmt->rowCount()) {
                flash_set('Заявка отправлена.');
                header('Location: requests.php', true, 303);
                exit;
            }
            http_response_code(409);
            $error = 'Заявка уже существует или предложение стало недоступно.';
        }
    } else {
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $status = $_POST['status'] ?? '';
        if (!$id || !is_string($status) || !isset($transitions[$status])) {
            http_response_code(400);
            $error = 'Выбрано недопустимое действие.';
        } else {
            $role = $transitions[$status][0];
            $stmt = $pdo->prepare("UPDATE requests SET status = ?, updated_at = CURRENT_TIMESTAMP
                                   WHERE id = ? AND $role = ? AND status = 'pending'");
            $stmt->execute([$status, $id, $userId]);
            if ($stmt->rowCount()) {
                flash_set('Статус заявки обновлён.');
                header('Location: requests.php', true, 303);
                exit;
            }
            $stmt = $pdo->prepare("SELECT 1 FROM requests WHERE id = ? AND $role = ?");
            $stmt->execute([$id, $userId]);
            if ($stmt->fetchColumn()) {
                http_response_code(409);
                $error = 'Статус этой заявки уже изменился.';
            } else {
                http_response_code(403);
                $error = 'Это действие с заявкой тебе недоступно.';
            }
        }
    }
}

$incoming = [];
$outgoing = [];
if (!array_key_exists('offer', $_GET)) {
    $stmt = $pdo->prepare('SELECT r.id, r.offer_id, r.sender_id, r.receiver_id, r.message, r.status, r.created_at,
                                  o.title, o.status AS offer_status, s.name AS sender, u.name AS receiver
                           FROM requests r JOIN offers o ON o.id = r.offer_id
                           JOIN users s ON s.id = r.sender_id JOIN users u ON u.id = r.receiver_id
                           WHERE r.sender_id = ? OR r.receiver_id = ?
                           ORDER BY r.created_at DESC, r.id DESC');
    $stmt->execute([$userId, $userId]);
    foreach ($stmt as $request) {
        if ((int) $request['receiver_id'] === $userId) {
            $incoming[] = $request;
        }
        if ((int) $request['sender_id'] === $userId) {
            $outgoing[] = $request;
        }
    }
}
$notice = $error === null && !$offer ? flash_get() : null;
page_header('Заявки', 'main', 'profile-page requests-page');
?>
<main class="profile">
    <header class="profile-head">
        <h1 class="dsp"><?= $offer ? 'Отклик на предложение' : 'Заявки' ?></h1>
    </header>
    <?php if ($error): ?><p class="alert" role="alert"><?= e($error) ?></p><?php endif; ?>
    <?php if ($notice): ?><p class="ok" role="status"><?= e($notice) ?></p><?php endif; ?>

    <?php if ($offer && (int) $offer['user_id'] !== $userId): ?>
        <p class="mu"><?= e($offer['title']) ?></p>
        <form class="profile-form offer-content" method="post" action="requests.php?offer=<?= $offerId ?>">
            <?= csrf_field() ?>
            <div class="fl">
                <label for="request-message">Сообщение автору</label>
                <textarea class="in profile-textarea" id="request-message" name="message" rows="5"
                          maxlength="1000" required placeholder="Расскажи, какая помощь тебе нужна"><?= e($message) ?></textarea>
            </div>
            <div class="profile-actions">
                <button class="btn pr" type="submit">Отправить заявку</button>
                <a class="btn" href="offers.php?id=<?= $offerId ?>">Отмена</a>
            </div>
        </form>
    <?php elseif (array_key_exists('offer', $_GET)): ?>
        <a class="lk" href="offers.php">К предложениям</a>
    <?php else: ?>
        <div class="request-grid">
            <?php foreach ([
                ['Входящие', $incoming, 'Здесь появятся отклики на твои предложения.', 'sender', ['accepted', 'rejected']],
                ['Исходящие', $outgoing, 'Здесь будут заявки, которые ты отправишь другим студентам.', 'receiver', ['cancelled']],
            ] as [$title, $entries, $emptyText, $person, $actions]): ?>
                <section>
                    <h2 class="dsp"><?= e($title) ?></h2>
                    <?php if (!$entries): ?>
                        <p class="mu"><?= e($emptyText) ?></p>
                    <?php else: ?>
                        <div class="offer-list">
                            <?php foreach ($entries as $entry): ?>
                                <article>
                                    <h3 class="dsp">
                                        <?php if ($entry['offer_status'] === 'active' || ($entry['offer_status'] === 'closed' && $person === 'sender')): ?>
                                            <a class="lk" href="offers.php?id=<?= (int) $entry['offer_id'] ?>"><?= e($entry['title']) ?></a>
                                        <?php else: ?>
                                            <?= e($entry['title']) ?>
                                        <?php endif; ?>
                                    </h3>
                                    <p class="mu"><?= e($entry[$person]) ?> · <?= e(format_date($entry['created_at'])) ?> · <?= e($labels[$entry['status']] ?? 'Статус неизвестен') ?></p>
                                    <p class="profile-bio"><?= e($entry['message']) ?></p>
                                    <?php if ($entry['status'] === 'pending'): ?>
                                        <form class="profile-actions request-actions" method="post" action="requests.php">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="id" value="<?= (int) $entry['id'] ?>">
                                            <?php foreach ($actions as $status): ?>
                                                <button class="btn sm<?= $status === 'accepted' ? ' pr' : '' ?>" type="submit"
                                                        name="status" value="<?= e($status) ?>"><?= e($transitions[$status][1]) ?></button>
                                            <?php endforeach; ?>
                                        </form>
                                    <?php endif; ?>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>
            <?php endforeach; ?>
        </div>
        <p><a class="lk" href="offers.php">К предложениям</a></p>
    <?php endif; ?>
</main>
<?php page_footer();
