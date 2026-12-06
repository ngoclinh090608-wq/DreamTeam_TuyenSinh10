<?php
require_once dirname(__DIR__) . '/includes/auth.php';
header('Location: ' . url('auth/login.php'), true, 302); exit;
