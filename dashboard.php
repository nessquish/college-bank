<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$user = require_login();
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$editing = $isPost || ($_GET['edit'] ?? '') === '1';
$values = array_intersect_key($user, array_flip(['name', 'bio', 'skills']));
$errors = [];
$limits = ['name' => 50, 'bio' => 1000, 'skills' => 300];

if ($isPost) {
    if (!verify_csrf($_POST['csrf'] ?? null)) {
        http_response_code(403);
        $errors['form'] = 'Форма устарела. Обновите страницу и попробуйте ещё раз.';
    } else {
        foreach ($limits as $field => $limit) {
            $input = $_POST[$field] ?? '';
            if (!is_string($input) || !preg_match('//u', $input) || str_contains($input, "\0")) {
                $errors[$field] = 'Введите корректный текст.';
                continue;
            }
            $values[$field] = trim(str_replace(["\r\n", "\r"], "\n", $input));
            if (str_len($values[$field]) > $limit) {
                $errors[$field] = 'Максимум ' . $limit . ' символов.';
            }
        }
        if (!isset($errors['name']) && str_len($values['name']) < 2) {
            $errors['name'] = 'Имя должно содержать от 2 до 50 символов.';
        }
        if (!isset($errors['name']) && preg_match('/[\x00-\x1F\x7F]/', $values['name'])) {
            $errors['name'] = 'Имя содержит недопустимые символы.';
        }

        if (!$errors) {
            $stmt = $pdo->prepare('UPDATE users SET name = ?, bio = ?, skills = ? WHERE id = ?');
            $stmt->execute([$values['name'], $values['bio'], $values['skills'], $user['id']]);
            flash_set('Изменения сохранены.');
            header('Location: dashboard.php', true, 303);
            exit;
        }
    }
}

$notice = $editing ? null : flash_get();
$skills = array_filter(array_map('trim', preg_split('/[,\r\n]+/', $user['skills'])), 'strlen');

page_header($editing ? 'Редактирование профиля' : 'Личный кабинет', 'main', 'profile-page');
?>
<main class="profile">
    <header class="profile-head">
        <h1 class="dsp">Личный кабинет</h1>
    </header>
    <?php if ($notice !== null): ?>
        <p class="ok" role="status"><?= e($notice) ?></p>
    <?php endif; ?>

    <div class="profile-grid">
        <section class="card profile-card" aria-labelledby="account-title">
            <div class="profile-card-heading">
                <h2 class="dsp" id="account-title">Мой профиль</h2>
                <?php if (!$editing): ?>
                    <a class="profile-edit-link" href="dashboard.php?edit=1">Редактировать</a>
                <?php endif; ?>
            </div>
            <div class="profile-identity">
                <span class="profile-icon" aria-hidden="true"><?= icon('user') ?></span>
                <div>
                    <p class="profile-name"><?= e($user['name']) ?></p>
                    <p class="mu"><?= e(user_role((int) $user['id'])) ?></p>
                </div>
            </div>
            <dl class="profile-meta">
                <div><dt>Электронная почта</dt><dd><?= e($user['email']) ?></dd></div>
                <div><dt>Дата регистрации</dt><dd><?= e(format_date($user['created_at'])) ?></dd></div>
            </dl>
        </section>

        <?php if ($editing): ?>
        <section class="card profile-card" aria-labelledby="edit-title">
            <h2 class="dsp" id="edit-title">Редактирование профиля</h2>
            <?php if (isset($errors['form'])): ?>
                <p class="alert" role="alert"><?= e($errors['form']) ?></p>
            <?php endif; ?>
            <form method="post" action="dashboard.php?edit=1" class="profile-form" novalidate>
                <?= csrf_field() ?>
                <?php field('name', 'Имя', 'text', 'user', 'Твоё имя', $values['name'], $errors['name'] ?? null, 'name'); ?>
                <?php foreach (['bio' => 'О себе', 'skills' => 'Навыки'] as $field => $label): ?>
                    <?php $error = $errors[$field] ?? null; ?>
                    <div class="fl">
                        <label for="profile-<?= e($field) ?>"><?= e($label) ?></label>
                        <textarea class="in profile-textarea<?= $error ? ' bad' : '' ?>" id="profile-<?= e($field) ?>"
                                  name="<?= e($field) ?>" rows="<?= $field === 'bio' ? 4 : 2 ?>"
                                  placeholder="<?= $field === 'bio' ? 'Расскажи о себе' : 'Укажи навыки через запятую' ?>"
                                  <?= $error ? 'aria-invalid="true" aria-describedby="error-' . e($field) . '"' : '' ?>><?= e($values[$field]) ?></textarea>
                        <?php if ($error): ?>
                            <p class="err" id="error-<?= e($field) ?>"><?= e($error) ?></p>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
                <div class="profile-actions">
                    <button class="btn pr" type="submit">Сохранить</button>
                    <a class="btn" href="dashboard.php">Отмена</a>
                </div>
            </form>
        </section>
        <?php else: ?>
        <section class="card profile-card" aria-labelledby="about-title">
            <h2 class="dsp" id="about-title">О себе</h2>
            <p class="profile-bio<?= $user['bio'] === '' ? ' mu' : '' ?>"><?= e($user['bio'] === '' ? 'Описание пока не добавлено.' : $user['bio']) ?></p>
            <div class="profile-skills">
                <h3 class="dsp">Навыки</h3>
                <?php if ($skills): ?>
                    <ul>
                        <?php foreach ($skills as $skill): ?>
                            <li><?= e($skill) ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <p class="mu">Навыки пока не указаны.</p>
                <?php endif; ?>
            </div>
        </section>
        <?php endif; ?>
    </div>
</main>
<?php page_footer();
