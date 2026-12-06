<?php
/**
 * Application bootstrap - loads configuration and shared libraries.
 * Every web page should include this file once.
 */

require_once dirname(__DIR__) . '/config/config.php';

$GLOBALS['b360_db_config'] = require dirname(__DIR__) . '/config/database.php';

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/auth.php';
