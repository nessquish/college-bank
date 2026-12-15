<?php
page_header($title, 'main', 'profile-page offers-page');
?>
<main class="profile">
    <header class="profile-head">
        <h1 class="dsp"><?= e($title) ?></h1>
        <?php if ($error === null && $user && in_array($action, ['catalog', 'mine'], true)): ?>
            <a class="btn pr" href="offers.php?action=create">Создать предложение</a>
        <?php endif; ?>
    </header>
    <?php if ($notice !== null): ?>
        <p class="ok" role="status"><?= e($notice) ?></p>
    <?php endif; ?>

    <?php if ($error !== null): ?>
        <a class="lk" href="offers.php">К предложениям</a>
    <?php elseif (in_array($action, ['catalog', 'mine'], true)): ?>
        <?php if ($user): ?>
            <nav class="tabs offer-tabs" aria-label="Разделы предложений">
                <a class="tab<?= $action === 'catalog' ? ' on' : '' ?>" href="offers.php">Каталог</a>
                <a class="tab<?= $action === 'mine' ? ' on' : '' ?>" href="offers.php?action=mine">Мои предложения</a>
            </nav>
        <?php endif; ?>
        <?php if ($action === 'catalog'): ?>
            <form class="catalog-filters" method="get" action="offers.php" aria-label="Поиск и фильтры">
                <div class="fl catalog-search">
                    <label for="catalog-q">Поиск</label>
                    <input class="in offer-control" id="catalog-q" name="q" type="search" maxlength="100"
                           value="<?= e($catalogFilters['q']) ?>" placeholder="По названию или описанию">
                </div>
                <?php
                $catalogOptions = [
                    'type' => ['Тип', ['' => 'Все типы'] + $types],
                    'category' => ['Категория', ['' => 'Все категории'] + $categories],
                    'sort' => ['Сортировка', ['created_at' => 'По дате', 'title' => 'По названию']],
                    'dir' => ['Порядок', ['desc' => 'По убыванию', 'asc' => 'По возрастанию']],
                ];
                ?>
                <?php foreach ($catalogOptions as $name => [$label, $options]): ?>
                    <div class="fl">
                        <label for="catalog-<?= e($name) ?>"><?= e($label) ?></label>
                        <select class="in offer-control" id="catalog-<?= e($name) ?>" name="<?= e($name) ?>">
                            <?php foreach ($options as $key => $option): ?>
                                <option value="<?= e((string) $key) ?>"<?= (string) $key === $catalogFilters[$name] ? ' selected' : '' ?>><?= e($option) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endforeach; ?>
                <div class="profile-actions catalog-actions">
                    <button class="btn pr sm" type="submit">Найти</button>
                    <a class="lk" href="offers.php">Сбросить</a>
                </div>
            </form>
        <?php endif; ?>
        <?php if (!$entries): ?>
            <section class="empty-card offer-empty">
                <h2 class="dsp"><?= $hasFilters ? 'Ничего не найдено' : 'Здесь пока ничего нет' ?></h2>
                <p class="mu"><?= $action === 'mine'
                    ? 'Твои предложения появятся здесь после публикации.'
                    : ($hasFilters ? 'Попробуй изменить запрос или сбросить фильтры.'
                        : 'Здесь появятся предложения, которыми поделятся студенты.') ?></p>
            </section>
        <?php else: ?>
            <div class="offer-list">
                <?php foreach ($entries as $entry): ?>
                    <article>
                        <h2 class="dsp"><a href="offers.php?id=<?= (int) $entry['id'] ?>"><?= e($entry['title']) ?></a></h2>
                        <?php $meta = array_filter([
                            $types[$entry['type']] ?? null, $entry['category'], $entry['author'],
                            $entry['created_at'] ? format_date($entry['created_at']) : null,
                            $action === 'mine' ? ($statuses[$entry['status']] ?? null) : null,
                        ]); ?>
                        <p class="mu"><?= e(implode(' · ', $meta)) ?></p>
                    </article>
                <?php endforeach; ?>
            </div>
            <?php if ($action === 'catalog' && $lastPage > 1): ?>
                <?php $pageLink = static fn (int $number): string =>
                    'offers.php?' . http_build_query([...$catalogFilters, 'page' => $number]); ?>
                <nav class="profile-actions catalog-pagination" aria-label="Страницы каталога">
                    <?php if ($catalogPage > 1): ?>
                        <a class="btn sm" href="<?= e($pageLink($catalogPage - 1)) ?>" rel="prev">Назад</a>
                    <?php endif; ?>
                    <span class="mu">Страница <?= $catalogPage ?> из <?= $lastPage ?></span>
                    <?php if ($catalogPage < $lastPage): ?>
                        <a class="btn sm" href="<?= e($pageLink($catalogPage + 1)) ?>" rel="next">Вперёд</a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    <?php elseif ($action === 'view'): ?>
        <article class="offer-content">
            <?php $meta = array_filter([
                $types[$offer['type']] ?? null, $offer['category'], $offer['author'],
                $offer['created_at'] ? format_date($offer['created_at']) : null,
                $statuses[$offer['status']] ?? null,
            ]); ?>
            <p class="mu"><?= e(implode(' · ', $meta)) ?></p>
            <p class="profile-bio"><?= e($offer['description']) ?></p>
            <div class="profile-actions">
                <a class="btn" href="offers.php">К каталогу</a>
                <?php if ((int) $offer['user_id'] === $userId): ?>
                    <a class="btn" href="offers.php?action=edit&amp;id=<?= $id ?>">Редактировать</a>
                    <a class="btn" href="offers.php?action=delete&amp;id=<?= $id ?>">Удалить</a>
                <?php elseif ($alreadyRequested): ?>
                    <a class="btn" href="requests.php">К моим заявкам</a>
                <?php elseif ($offer['status'] === 'active'): ?>
                    <a class="btn pr" href="requests.php?offer=<?= $id ?>">Откликнуться</a>
                <?php endif; ?>
            </div>
        </article>
    <?php elseif ($action === 'delete'): ?>
        <p class="mu">Предложение «<?= e($offer['title']) ?>» исчезнет из каталога и списка твоих публикаций.</p>
        <form class="profile-actions" method="post" action="offers.php?action=delete&amp;id=<?= $id ?>">
            <?= csrf_field() ?>
            <button class="btn offer-danger" type="submit">Удалить предложение</button>
            <a class="btn" href="offers.php?id=<?= $id ?>">Отмена</a>
        </form>
    <?php else: ?>
        <form class="profile-form offer-content" method="post"
              action="<?= $action === 'edit' ? 'offers.php?action=edit&amp;id=' . $id : 'offers.php?action=create' ?>">
            <?= csrf_field() ?>
            <?php foreach (['title' => 'Название', 'description' => 'Описание', 'type' => 'Тип', 'category_id' => 'Категория', 'status' => 'Статус'] as $name => $label): ?>
                <?php if ($name === 'status' && $action === 'create') { continue; } ?>
                <?php
                $errorText = $errors[$name] ?? null;
                $attributes = $errorText ? ' aria-invalid="true" aria-describedby="error-' . $name . '"' : '';
                $class = 'in offer-control' . ($errorText ? ' bad' : '');
                ?>
                <div class="fl">
                    <label for="offer-<?= e($name) ?>"><?= e($label) ?></label>
                    <?php if ($name === 'title'): ?>
                        <input class="<?= e($class) ?>" id="offer-title" name="title" value="<?= e($values['title']) ?>" maxlength="100" required<?= $attributes ?>>
                    <?php elseif ($name === 'description'): ?>
                        <textarea class="<?= e($class) ?> profile-textarea" id="offer-description" name="description" rows="6" maxlength="3000" required<?= $attributes ?>><?= e($values['description']) ?></textarea>
                    <?php else: ?>
                        <?php $options = ['type' => $types, 'category_id' => $categories, 'status' => $statuses][$name]; ?>
                        <select class="<?= e($class) ?>" id="offer-<?= e($name) ?>" name="<?= e($name) ?>" required<?= $attributes ?>>
                            <?php if ($name === 'category_id'): ?><option value="">Выбери категорию</option><?php endif; ?>
                            <?php foreach ($options as $key => $option): ?>
                                <option value="<?= e((string) $key) ?>"<?= (string) $key === (string) $values[$name] ? ' selected' : '' ?>><?= e($option) ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                    <?php if ($errorText): ?><p class="err" id="error-<?= e($name) ?>"><?= e($errorText) ?></p><?php endif; ?>
                </div>
            <?php endforeach; ?>
            <div class="profile-actions">
                <button class="btn pr" type="submit"><?= $action === 'edit' ? 'Сохранить' : 'Опубликовать' ?></button>
                <a class="btn" href="<?= $action === 'edit' ? 'offers.php?id=' . $id : 'offers.php?action=mine' ?>">Отмена</a>
            </div>
        </form>
    <?php endif; ?>
</main>
<?php page_footer();
