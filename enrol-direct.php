<?php
// Old address of the normal sign-up page. It now lives at enroll.php.
require __DIR__ . '/lib/bootstrap.php';
redirect('enroll.php' . (isset($_GET['c']) ? '?c=' . urlencode((string)$_GET['c']) : ''));
