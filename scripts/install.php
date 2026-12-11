<?php
// CLI only. Creates new prefixed tables; never drops or replaces existing data.
if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__) . '/app/bootstrap.php';
require_once ROOT . '/app/schema.php';
mmsei_install_schema();
echo "Database schema and 24 editable courses are ready. Existing records were preserved.\n";
