<?php
session_start();

if (!empty($_SESSION['loggedin']) && !empty($_SESSION['id'])) {
    header('Location: dashboard.php');
    exit;
}

header('Location: signin.php');
exit;
