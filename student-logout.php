<?php
require __DIR__ . '/lib/bootstrap.php';
unset($_SESSION['student']); session_regenerate_id(true);
flash('You have been signed out.');
redirect('student-login.php');
