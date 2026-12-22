<?php
require __DIR__ . '/lib/bootstrap.php';
unset($_SESSION['partner']); session_regenerate_id(true);
flash('You have been signed out.'); redirect('partner.php');
