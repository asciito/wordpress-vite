<?php

declare(strict_types=1);

// Test drop-in: WordPress uses SQLite instead of MySQL, so the tests need no database server.
require dirname(__DIR__, 4).'/vendor/aaemnnosttv/wp-sqlite-db/src/db.php';
