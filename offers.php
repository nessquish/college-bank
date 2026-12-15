<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/app/Models/OfferModel.php';
require __DIR__ . '/app/Controllers/OfferController.php';

(new OfferController(new OfferModel($pdo)))->index();
