<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

logout_user();
session_start();
set_flash('success', 'You have been signed out safely.');
header('Location: ' . url('login.php'));
exit;
