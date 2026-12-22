<?php

define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('DB_PORT') ?: '3306');
define('DB_NAME', getenv('DB_NAME') ?: 'CinemaTaket');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') ?: '');

define('ALLOWED_ORIGIN', getenv('ALLOWED_ORIGIN') ?: 'https://cinema-tecker-booking-frontend.vercel.app');
