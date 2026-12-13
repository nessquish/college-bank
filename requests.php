<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

require_login();
page_header('Заявки', 'main', 'profile-page requests-page');
?>
<main class="profile empty-page">
    <section class="card empty-card">
        <h1 class="dsp">Здесь пока ничего нет</h1>
        <p class="mu">Здесь появятся заявки на твою помощь и отклики на предложения других студентов.</p>
        <a class="empty-link" href="offers.php">К предложениям</a>
    </section>
</main>
<?php page_footer();
