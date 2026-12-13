<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

require_login();
page_header('Предложения', 'main', 'profile-page offers-page');
?>
<main class="profile empty-page">
    <section class="card empty-card">
        <h1 class="dsp">Здесь пока ничего нет</h1>
        <p class="mu">Когда ты опубликуешь предложение помощи, оно появится здесь.</p>
        <a class="empty-link" href="dashboard.php">Вернуться в личный кабинет</a>
    </section>
</main>
<?php page_footer();
