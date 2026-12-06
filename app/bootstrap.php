<?php
declare(strict_types=1);

use App\Core\Env;

require __DIR__ . '/../vendor/autoload.php';

Env::load(__DIR__ . '/../.env');
date_default_timezone_set('Asia/Colombo');
define('BASE_PATH', dirname(__DIR__));
